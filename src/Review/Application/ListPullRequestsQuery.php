<?php

declare(strict_types=1);

namespace App\Review\Application;

final readonly class ListPullRequestsQuery
{
    public function __construct(
        public string $actorId,
        public string $organizationId,
        public string $projectId,
    ) {
    }
}
