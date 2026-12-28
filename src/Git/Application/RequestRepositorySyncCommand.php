<?php

declare(strict_types=1);

namespace App\Git\Application;

final readonly class RequestRepositorySyncCommand
{
    public function __construct(
        public string $actorId,
        public string $organizationId,
        public string $projectId,
    ) {
    }
}
