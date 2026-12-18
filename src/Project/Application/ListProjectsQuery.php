<?php

declare(strict_types=1);

namespace App\Project\Application;

final readonly class ListProjectsQuery
{
    public function __construct(
        public string $actorId,
        public string $organizationId,
    ) {
    }
}
