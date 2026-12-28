<?php

declare(strict_types=1);

namespace App\Tests\Unit\Analysis\Infrastructure;

use App\Analysis\Domain\AnalysisUnavailable;
use App\Analysis\Domain\Severity;
use App\Analysis\Infrastructure\AnalysisPrompt;
use App\Analysis\Infrastructure\AnalysisReportParser;
use App\Analysis\Infrastructure\Claude\ClaudeCodeAnalyzer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Todo con HTTP simulado: este adaptador no se ha ejecutado contra la API real de Claude (ADR 0010).
 */
final class ClaudeCodeAnalyzerTest extends TestCase
{
    private const CODE = "<?php\n\necho \$_GET['name'];\n";

    #[Test]
    public function asksClaudeForAJsonReportOfTheNumberedCode(): void
    {
        $response = self::message(self::report());

        $this->analyzer($response)->analyze('src/Hello.php', self::CODE);

        self::assertSame('POST', $response->getRequestMethod());
        self::assertSame('https://api.anthropic.com/v1/messages', $response->getRequestUrl());

        $options = $response->getRequestOptions();
        self::assertSame(['x-api-key: clave-de-prueba'], $options['normalized_headers']['x-api-key']);
        self::assertSame(['anthropic-version: 2026-10-21'], $options['normalized_headers']['anthropic-version']);

        self::assertIsString($options['body']);
        $body = json_decode($options['body'], true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('claude-haiku-5-5', $body['model']);
        self::assertSame(8000, $body['max_tokens']);
        self::assertSame('json_schema', $body['output_config']['format']['type']);
        self::assertFalse($body['output_config']['format']['schema']['additionalProperties']);
        self::assertStringContainsString('revisor de código PHP', $body['system']);
        self::assertSame('user', $body['messages'][0]['role']);
        self::assertStringContainsString("3| echo \$_GET['name'];", $body['messages'][0]['content']);
        // Esta versión de la API responde 400 si se envía.
        self::assertArrayNotHasKey('temperature', $body);
    }

    #[Test]
    public function returnsTheReportIgnoringTheThinkingBlock(): void
    {
        $report = $this->analyzer(self::message(self::report()))->analyze('src/Hello.php', self::CODE);

        self::assertSame(40, $report->score);
        self::assertCount(1, $report->findings);
        self::assertSame(3, $report->findings[0]->line);
        self::assertSame(Severity::High, $report->findings[0]->severity);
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
        yield 'no es JSON' => [self::message('lo siento')];
        yield 'cortada por longitud' => [self::message(self::report(), 'max_tokens')];
        yield 'rechazada por el modelo' => [self::message(self::report(), 'refusal')];
        yield 'no cumple el esquema' => [self::message(self::report(), 'schema_enforcement_failed')];
        yield 'sin contenido' => [new MockResponse('{"stop_reason":"end_turn","content":[]}', ['response_headers' => ['content-type: application/json']])];
        yield 'clave rechazada' => [new MockResponse('{}', ['http_code' => 401])];
        yield 'saturada' => [new MockResponse('{}', ['http_code' => 529])];
        yield 'transporte caído' => [new MockResponse('', ['error' => 'host unreachable'])];
    }

    #[Test]
    public function theRateLimitSaysWhenToRetryButTheSpendLimitDoesNot(): void
    {
        self::assertSame(12, $this->rateLimited(['retry-after: 12'])->retryAfterSeconds);
        // Sin cabecera (por ejemplo, tope de gasto agotado) no se reintenta solo.
        self::assertNull($this->rateLimited([])->retryAfterSeconds);
    }

    #[Test]
    public function theErrorMessageDoesNotLeakTheKeyOrTheResponse(): void
    {
        try {
            $this->analyzer(new MockResponse('{"error":"detalle interno"}', ['http_code' => 500]))->analyze('src/Hello.php', self::CODE);
            self::fail('Debía fallar.');
        } catch (AnalysisUnavailable $e) {
            self::assertStringNotContainsString('clave-de-prueba', $e->getMessage());
            self::assertStringNotContainsString('detalle interno', $e->getMessage());
        }
    }

    #[Test]
    public function withoutAKeyNothingIsSent(): void
    {
        $http = new MockHttpClient([]);
        $analyzer = new ClaudeCodeAnalyzer($http, new AnalysisPrompt(), new AnalysisReportParser(), '', 'claude-haiku-5-5');

        try {
            $analyzer->analyze('src/Hello.php', self::CODE);
            self::fail('Debía fallar.');
        } catch (AnalysisUnavailable $e) {
            self::assertSame(AnalysisUnavailable::notConfigured()->getMessage(), $e->getMessage());
            self::assertSame(0, $http->getRequestsCount());
        }
    }

    private function analyzer(MockResponse $response): ClaudeCodeAnalyzer
    {
        return new ClaudeCodeAnalyzer(new MockHttpClient($response), new AnalysisPrompt(), new AnalysisReportParser(), 'clave-de-prueba', 'claude-haiku-5-5');
    }

    /**
     * @param list<string> $headers
     */
    private function rateLimited(array $headers): AnalysisUnavailable
    {
        try {
            $this->analyzer(new MockResponse('{}', ['http_code' => 429, 'response_headers' => $headers]))->analyze('src/Hello.php', self::CODE);
        } catch (AnalysisUnavailable $e) {
            return $e;
        }

        self::fail('Debía fallar.');
    }

    /**
     * @return array<string, mixed>
     */
    private static function report(): array
    {
        return [
            'score' => 40,
            'summary' => 'Vulnerable a XSS.',
            'findings' => [[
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
    private static function message(array|string $content, string $stopReason = 'end_turn'): MockResponse
    {
        $text = \is_string($content) ? $content : json_encode($content, \JSON_THROW_ON_ERROR);

        return new MockResponse(
            json_encode([
                'type' => 'message',
                'role' => 'assistant',
                'stop_reason' => $stopReason,
                'content' => [
                    ['type' => 'thinking', 'thinking' => '', 'signature' => 'firma'],
                    ['type' => 'text', 'text' => $text],
                ],
            ], \JSON_THROW_ON_ERROR),
            ['response_headers' => ['content-type: application/json']],
        );
    }
}
