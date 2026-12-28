<?php

declare(strict_types=1);

namespace App\Tests\Unit\Analysis\Domain;

use App\Analysis\Domain\AnalysisReport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AnalysisReportTest extends TestCase
{
    #[Test]
    public function acceptsTheScoreLimits(): void
    {
        self::assertSame(0, (new AnalysisReport(0, 'Mal', []))->score);
        self::assertSame(100, (new AnalysisReport(100, 'Bien', []))->score);
    }

    #[Test]
    #[DataProvider('scoresOutOfRange')]
    public function rejectsAScoreOutOfRange(int $score): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new AnalysisReport($score, 'Resumen', []);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function scoresOutOfRange(): iterable
    {
        yield 'negativa' => [-1];
        yield 'mayor de 100' => [101];
    }
}
