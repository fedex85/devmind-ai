<?php

declare(strict_types=1);

namespace App\Health\Infrastructure\Probe;

use App\Health\Domain\DependencyProbe;
use App\Health\Domain\ProbeResult;
use Doctrine\DBAL\Connection;

final readonly class PostgresProbe implements DependencyProbe
{
    public function __construct(private Connection $connection)
    {
    }

    public function name(): string
    {
        return 'postgres';
    }

    public function check(): ProbeResult
    {
        $this->connection->executeQuery('SELECT 1');

        return ProbeResult::up($this->name());
    }
}
