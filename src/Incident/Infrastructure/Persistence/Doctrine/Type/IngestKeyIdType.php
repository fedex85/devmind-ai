<?php

declare(strict_types=1);

namespace App\Incident\Infrastructure\Persistence\Doctrine\Type;

use App\Incident\Domain\IngestKeyId;
use App\Shared\Infrastructure\Persistence\Doctrine\UuidIdType;

final class IngestKeyIdType extends UuidIdType
{
    protected function idClass(): string
    {
        return IngestKeyId::class;
    }
}
