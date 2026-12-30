<?php

declare(strict_types=1);

namespace App\Incident\Domain;

enum Severity: string
{
    case Critical = 'critical';
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    public function isWorseThan(self $other): bool
    {
        return $this->rank() > $other->rank();
    }

    private function rank(): int
    {
        return match ($this) {
            self::Critical => 3,
            self::High => 2,
            self::Medium => 1,
            self::Low => 0,
        };
    }
}
