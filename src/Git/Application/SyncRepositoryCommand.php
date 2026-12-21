<?php

declare(strict_types=1);

namespace App\Git\Application;

final readonly class SyncRepositoryCommand
{
    public function __construct(
        public string $organizationId,
        public string $projectId,
        public string $requestedBy,
    ) {
    }
}
