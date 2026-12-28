<?php

declare(strict_types=1);

namespace App\Tests\Unit\Analysis\Infrastructure;

use App\Analysis\Domain\AnalysisUnavailable;
use App\Analysis\Domain\Severity;
use App\Analysis\Infrastructure\AnalysisPrompt;
use App\Analysis\Infrastructure\AnalysisReportParser;
use App\Analysis\Infrastructure\Groq\GroqCodeAnalyzer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GroqCodeAnalyzerTest extends TestCase
{
    private const CODE = "<?php\n\necho \$_GET['name'];\n";

    #[Test]
    public function asksGroqForAStrictJsonReportOfTheNumberedCode(): void
    {
        $response = self::completion(self::report());

        $this->analyzer($response)->analyze('src/Hello.php', self::CODE);

        self::assertSame('POST', $response->getRequestMethod());
        self::assertSame('https://api.groq.com/openai/v1/chat/completions', $response->getRequestUrl());

        $options = $response->getRequestOptions();
        self::assertSame(['Authorization: Bearer clave-de-prueba'], $options['normalized_headers']['authorization']);

        self::assertIsString($options['body']);
        $body = json_decode($options['body'], true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('openai/gpt-oss-120b', $body['model']);
        self::assertSame('low', $body['reasoning_effort']);
        self::assertFalse($body['include_reasoning']);
        self::assertSame(2500, $body['max_completion_tokens']);
        self::assertSame('json_schema', $body['response_format']['type']);
        self::assertTrue($body['response_format']['json_schema']['strict']);
        self::assertSame('system', $body['messages'][0]['role']);
        self::assertStringContainsString('src/Hello.php', $body['messages'][1]['content']);
        self::assertStringContainsString("3| echo \$_GET['name'];", $body['messages'][1]['content']);
    }

    #[Test]
    public function returnsTheReport(): void
    {
        $report = $this->analyzer(self::completion(self::report()))->analyze('src/Hello.php', self::CODE);

        self::assertSame(40, $report->score);
        self::assertSame('Vulnerable a XSS.', $report->summary);
        self::assertCount(1, $report->findings);
        self::assertSame(3, $report->findings[0]->line);
        self::assertSame(Severity::High, $report->findings[0]->severity);
        self::assertSame('XSS reflejado', $report->findings[0]->title);
        self::assertSame('Se imprime una entrada sin escapar.', $report->findings[0]->explanation);
        self::assertSame('Usa htmlspecialchars().', $report->findings[0]->suggestion);
    }

    #[Test]
    #[DataProvider('linesThatDoNotPointAtTheFile')]
    public function aLineThatIsNotInTheFileIsDropped(?int $line): void
    {
        $report = $this->analyzer(self::completion(self::report(['line' => $line])))->analyze('src/Hello.php', self::CODE);

        self::assertNull($report->findings[0]->line);
    }

    /**
     * @return iterable<string, array{?int}>
     */
    public static function linesThatDoNotPointAtTheFile(): iterable
    {
        yield 'sin línea' => [null];
        yield 'cero' => [0];
        yield 'más allá del final' => [99];
    }

    #[Test]
    #[DataProvider('unusableAnswers')]
    public function anUnusableAnswerIsRejected(MockResponse $response): void
    {
        $this->expectException(AnalysisUnavailable::class);

        $this->analyzer($response)->analyze('src/Hello.php', self::CODE);
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function unusableAnswers(): iterable
    {
        yield 'no es JSON' => [self::completion('lo siento')];
        yield 'puntuación fuera de rango' => [self::completion(['score' => 101] + self::report())];
        yield 'gravedad desconocida' => [self::completion(self::report(['severity' => 'fatal']))];
        yield 'sin hallazgos' => [self::completion(['score' => 1, 'summary' => 'x'])];
        yield 'cortada por longitud' => [self::completion(self::report(), 'length')];
        yield 'sin opciones' => [new MockResponse('{"choices":[]}', ['response_headers' => ['content-type: application/json']])];
        yield 'error del servidor' => [new MockResponse('{}', ['http_code' => 500])];
        yield 'clave rechazada' => [new MockResponse('{}', ['http_code' => 401])];
        yield 'transporte caído' => [new MockResponse('', ['error' => 'host unreachable'])];
    }

    #[Test]
    public function theRateLimitSaysWhenToRetry(): void
    {
        $response = new MockResponse('{}', ['http_code' => 429, 'response_headers' => ['retry-after: 12']]);

        try {
            $this->analyzer($response)->analyze('src/Hello.php', self::CODE);
            self::fail('Debía fallar.');
        } catch (AnalysisUnavailable $e) {
            self::assertSame(12, $e->retryAfterSeconds);
        }
    }

    #[Test]
    public function theErrorMessageDoesNotLeakTheKeyOrTheResponse(): void
    {
        $response = new MockResponse('{"error":"detalle interno"}', ['http_code' => 500]);

        try {
            $this->analyzer($response)->analyze('src/Hello.php', self::CODE);
            self::fail('Debía fallar.');
        } catch (AnalysisUnavailable $e) {
            self::assertStringNotContainsString('clave-de-prueba', $e->getMessage());
            self::assertStringNotContainsString('detalle interno', $e->getMessage());
        }
    }

    #[Test]
    public function withoutAKeyNothingIsSent(): void
    {
        // MockHttpClient sin respuestas falla si se hace cualquier petición.
        $analyzer = new GroqCodeAnalyzer(new MockHttpClient([]), new AnalysisPrompt(), new AnalysisReportParser(), '', 'openai/gpt-oss-120b');

        $this->expectException(AnalysisUnavailable::class);

        $analyzer->analyze('src/Hello.php', self::CODE);
    }

    private function analyzer(MockResponse $response): GroqCodeAnalyzer
    {
        return new GroqCodeAnalyzer(new MockHttpClient($response), new AnalysisPrompt(), new AnalysisReportParser(), 'clave-de-prueba', 'openai/gpt-oss-120b');
    }

    /**
     * @param array<string, mixed> $finding
     *
     * @return array<string, mixed>
     */
    private static function report(array $finding = []): array
    {
        return [
            'score' => 40,
            'summary' => 'Vulnerable a XSS.',
            'findings' => [$finding + [
                'line' => 3,
                'severity' => 'high',
                'title' => 'XSS reflejado',
                'explanation' => 'Se imprime una entrada sin escapar.',
                'suggestion' => 'Usa htmlspecialchars().',
            ]],
        ];
    }

    /**
     * @param array<string, mixed>|string $content
     */
    private static function completion(array|string $content, string $finishReason = 'stop'): MockResponse
    {
        $text = \is_string($content) ? $content : json_encode($content, \JSON_THROW_ON_ERROR);

        return new MockResponse(
            json_encode(['choices' => [['finish_reason' => $finishReason, 'message' => ['content' => $text]]]], \JSON_THROW_ON_ERROR),
            ['response_headers' => ['content-type: application/json']],
        );
    }
}
