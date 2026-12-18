<?php

declare(strict_types=1);

namespace App\Tests\Unit\Health\Application;

use App\Health\Application\GetHealthReport;
use App\Health\Domain\DependencyProbe;
use App\Health\Domain\ProbeResult;
use App\Health\Domain\Status;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class GetHealthReportTest extends TestCase
{
    #[Test]
    public function collectsTheResultOfEveryProbe(): void
    {
        $handler = new GetHealthReport([
            self::probe('php', ProbeResult::up('php')),
            self::probe('redis', ProbeResult::up('redis')),
        ]);

        $report = $handler();

        self::assertCount(2, $report->results);
        self::assertSame(Status::Up, $report->status());
    }

    #[Test]
    public function aFailingProbeMakesTheReportDown(): void
    {
        $handler = new GetHealthReport([
            self::probe('php', ProbeResult::up('php')),
            self::probe('redis', ProbeResult::down('redis', 'timeout')),
        ]);

        self::assertSame(Status::Down, $handler()->status());
    }

    #[Test]
    public function aProbeThatThrowsIsReportedAsDownInsteadOfBreakingTheReport(): void
    {
        $exploding = new class implements DependencyProbe {
            public function name(): string
            {
                return 'postgres';
            }

            public function check(): ProbeResult
            {
                throw new \RuntimeException('secret connection string leaked here');
            }
        };

        $report = (new GetHealthReport([$exploding]))();

        self::assertSame(Status::Down, $report->status());
        self::assertSame('postgres', $report->results[0]->name);
        // La excepción interna nunca debe filtrarse en la respuesta (OWASP A09/A05).
        self::assertStringNotContainsString('secret', $report->results[0]->detail);
    }

    private static function probe(string $name, ProbeResult $result): DependencyProbe
    {
        return new class($name, $result) implements DependencyProbe {
            public function __construct(
                private readonly string $name,
                private readonly ProbeResult $result,
            ) {
            }

            public function name(): string
            {
                return $this->name;
            }

            public function check(): ProbeResult
            {
                return $this->result;
            }
        };
    }
}
