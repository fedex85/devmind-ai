<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Domain\Clock;

final readonly class FixedClock implements Clock
{
    public function __construct(private \DateTimeImmutable $now = new \DateTimeImmutable('2026-12-18T10:00:00+00:00'))
    {
    }

    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }
}
