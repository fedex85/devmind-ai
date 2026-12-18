<?php

declare(strict_types=1);

namespace App\Tests\Unit\Health\Domain;

use App\Health\Domain\HealthReport;
use App\Health\Domain\ProbeResult;
use App\Health\Domain\Status;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class HealthReportTest extends TestCase
{
    #[Test]
    public function reportWithoutChecksIsUp(): void
    {
        $report = new HealthReport([]);

        self::assertSame(Status::Up, $report->status());
        self::assertTrue($report->isHealthy());
    }

    #[Test]
    public function reportIsUpWhenAllChecksAreUp(): void
    {
        $report = new HealthReport([
            ProbeResult::up('php'),
            ProbeResult::up('postgres'),
        ]);

        self::assertSame(Status::Up, $report->status());
    }

    #[Test]
    public function reportIsDownWhenAnyCheckIsDown(): void
    {
        $report = new HealthReport([
            ProbeResult::up('php'),
            ProbeResult::down('postgres', 'connection refused'),
        ]);

        self::assertSame(Status::Down, $report->status());
        self::assertFalse($report->isHealthy());
    }

    #[Test]
    public function reportIsSerializableToArray(): void
    {
        $report = new HealthReport([
            ProbeResult::up('php'),
            ProbeResult::down('redis', 'timeout'),
        ]);

        self::assertSame([
            'status' => 'down',
            'checks' => [
                'php' => ['status' => 'up', 'detail' => ''],
                'redis' => ['status' => 'down', 'detail' => 'timeout'],
            ],
        ], $report->toArray());
    }
}
