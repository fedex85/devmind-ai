<?php

declare(strict_types=1);

namespace App\Tests\Unit\Health\Infrastructure;

use App\Health\Application\GetHealthReport;
use App\Health\Domain\Status;
use App\Health\Infrastructure\Probe\RedisProbe;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RedisProbeTest extends TestCase
{
    #[Test]
    public function withoutAnAddressThereIsNothingToCheck(): void
    {
        $result = (new RedisProbe(''))->check();

        self::assertSame('redis', $result->name);
        self::assertSame(Status::Up, $result->status);
        self::assertSame('not configured', $result->detail);
    }

    #[Test]
    public function anUnreachableServerIsReportedDownWithoutDetails(): void
    {
        $report = (new GetHealthReport([new RedisProbe('redis://usuario:secreto@127.0.0.1:1')]))();

        self::assertFalse($report->isHealthy());
        self::assertSame(['redis' => ['status' => 'down', 'detail' => 'check failed']], $report->toArray()['checks']);
    }

    #[Test]
    public function aServerThatAcceptsTheConnectionButNeverAnswersIsDown(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($server);

        try {
            $report = (new GetHealthReport([new RedisProbe('redis://'.stream_socket_get_name($server, false))]))();
        } finally {
            fclose($server);
        }

        self::assertFalse($report->isHealthy());
    }
}
