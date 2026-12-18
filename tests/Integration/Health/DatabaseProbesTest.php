<?php

declare(strict_types=1);

namespace App\Tests\Integration\Health;

use App\Health\Domain\Status;
use App\Health\Infrastructure\Probe\MongoProbe;
use App\Health\Infrastructure\Probe\PostgresProbe;
use App\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class DatabaseProbesTest extends IntegrationTestCase
{
    #[Test]
    public function postgresProbeReportsUp(): void
    {
        $result = (new PostgresProbe($this->entityManager->getConnection()))->check();

        self::assertSame('postgres', $result->name);
        self::assertSame(Status::Up, $result->status);
    }

    #[Test]
    public function mongoProbeReportsUp(): void
    {
        $result = (new MongoProbe($this->documentManager))->check();

        self::assertSame('mongo', $result->name);
        self::assertSame(Status::Up, $result->status);
    }
}
