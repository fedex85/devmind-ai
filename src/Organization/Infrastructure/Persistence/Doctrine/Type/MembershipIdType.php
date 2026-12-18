<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Persistence\Doctrine\Type;

use App\Organization\Domain\MembershipId;
use App\Shared\Infrastructure\Persistence\Doctrine\UuidIdType;

final class MembershipIdType extends UuidIdType
{
    protected function idClass(): string
    {
        return MembershipId::class;
    }
}
