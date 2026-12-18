<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine\Type;

use App\Identity\Domain\UserId;
use App\Shared\Infrastructure\Persistence\Doctrine\UuidIdType;

final class UserIdType extends UuidIdType
{
    protected function idClass(): string
    {
        return UserId::class;
    }
}
