<?php

declare(strict_types=1);

namespace App\Tests\Unit\Incident\Domain;

use App\Incident\Domain\ErrorReport;
use App\Incident\Domain\EventId;
use App\Incident\Domain\Severity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ErrorReportTest extends TestCase
{
    #[Test]
    #[DataProvider('levels')]
    public function theSeverityComesFromTheLevel(string $level, Severity $expected): void
    {
        self::assertSame($expected, $this->report(level: $level)->severity());
    }

    /**
     * @return iterable<string, array{string, Severity}>
     */
    public static function levels(): iterable
    {
        yield 'emergency' => ['emergency', Severity::Critical];
        yield 'alert' => ['alert', Severity::Critical];
        yield 'critical' => ['critical', Severity::Critical];
        yield 'error' => ['error', Severity::High];
        yield 'warning' => ['warning', Severity::Medium];
        yield 'notice' => ['notice', Severity::Low];
        yield 'info' => ['info', Severity::Low];
        yield 'debug' => ['debug', Severity::Low];
    }

    #[Test]
    public function secretsNullBytesAndLongTextsNeverGetIn(): void
    {
        $report = $this->report(message: "password=hunter2\0".str_repeat('á', 5000), trace: str_repeat('x', 50_000));

        self::assertStringNotContainsString('hunter2', $report->message);
        self::assertStringNotContainsString("\0", $report->message);
        self::assertSame(1000, mb_strlen($report->message));
        self::assertSame(20_000, mb_strlen($report->trace));
    }

    #[Test]
    public function theMomentIsKeptInUtc(): void
    {
        self::assertSame('2026-12-28T09:00:00+00:00', $this->report()->occurredAt->format('c'));
    }

    #[Test]
    public function aLineThatCannotBeStoredIsDropped(): void
    {
        self::assertSame(3, $this->report()->line);
        self::assertNull($this->report(line: 0)->line);
        self::assertNull($this->report(line: 3_000_000_000)->line);
    }

    #[Test]
    public function anUnknownLevelIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->report(level: 'fatal');
    }

    #[Test]
    public function theExceptionClassIsRequired(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->report(class: '  ');
    }

    private function report(string $level = 'error', string $class = 'App\E', string $message = 'Falla', string $trace = '', int $line = 3): ErrorReport
    {
        return ErrorReport::create(EventId::generate(), $level, $class, $message, 'src/A.php', $line, $trace, 'prod', new \DateTimeImmutable('2026-12-28T10:00:00+01:00'));
    }
}
