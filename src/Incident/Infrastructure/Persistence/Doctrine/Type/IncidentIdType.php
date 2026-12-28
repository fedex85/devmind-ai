<?php

declare(strict_types=1);

namespace App\Incident\Infrastructure\Persistence\Doctrine\Type;

use App\Incident\Domain\IncidentId;
use App\Shared\Infrastructure\Persistence\Doctrine\UuidIdType;

final class IncidentIdType extends UuidIdType
{
    protected function idClass(): string
    {
        return IncidentId::class;
    }
}
