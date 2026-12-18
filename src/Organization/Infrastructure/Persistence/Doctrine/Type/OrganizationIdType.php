<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Persistence\Doctrine\Type;

use App\Organization\Domain\OrganizationId;
use App\Shared\Infrastructure\Persistence\Doctrine\UuidIdType;

final class OrganizationIdType extends UuidIdType
{
    protected function idClass(): string
    {
        return OrganizationId::class;
    }
}
