<?php

declare(strict_types=1);

namespace App\Project\Infrastructure\Persistence\Doctrine\Type;

use App\Project\Domain\ProjectId;
use App\Shared\Infrastructure\Persistence\Doctrine\UuidIdType;

final class ProjectIdType extends UuidIdType
{
    protected function idClass(): string
    {
        return ProjectId::class;
    }
}
