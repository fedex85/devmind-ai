<?php

declare(strict_types=1);

namespace App\Tests\Unit\Analysis\Infrastructure;

use App\Analysis\Domain\AnalysisReport;
use App\Analysis\Domain\Severity;
use App\Analysis\Infrastructure\AnalysisPrompt;
use App\Analysis\Infrastructure\AnalysisReportParser;
use App\Analysis\Infrastructure\LanguageModelCodeAnalyzer;
use App\Shared\Domain\LanguageModelUnavailable;
use App\Tests\Support\FakeLanguageModel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LanguageModelCodeAnalyzerTest extends TestCase
{
    private const CODE = "<?php\n\necho \$_GET['name'];\n";

    #[Test]
    public function sendsTheNumberedCodeAndReturnsTheReport(): void
    {
        $model = FakeLanguageModel::answering(self::report());

        $report = $this->analyze($model);

        self::assertStringContainsString('src/Hello.php', $model->asked['user'] ?? '');
        self::assertStringContainsString("3| echo \$_GET['name'];", $model->asked['user'] ?? '');
        self::assertStringContainsString('revisor de código PHP', $model->asked['system'] ?? '');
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
        self::assertNull($this->analyze(FakeLanguageModel::answering(self::report(['line' => $line])))->findings[0]->line);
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
    public function anUnusableAnswerIsRejected(FakeLanguageModel $model): void
    {
        $this->expectException(LanguageModelUnavailable::class);

        $this->analyze($model);
    }

    /**
     * @return iterable<string, array{FakeLanguageModel}>
     */
    public static function unusableAnswers(): iterable
    {
        yield 'no es JSON' => [new FakeLanguageModel('lo siento')];
        yield 'puntuación fuera de rango' => [FakeLanguageModel::answering(['score' => 101] + self::report())];
        yield 'gravedad desconocida' => [FakeLanguageModel::answering(self::report(['severity' => 'fatal']))];
        yield 'sin hallazgos' => [FakeLanguageModel::answering(['score' => 1, 'summary' => 'x'])];
    }

    private function analyze(FakeLanguageModel $model): AnalysisReport
    {
        return (new LanguageModelCodeAnalyzer($model, new AnalysisPrompt(), new AnalysisReportParser()))->analyze('src/Hello.php', self::CODE);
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
}
