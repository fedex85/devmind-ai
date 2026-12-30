<?php

declare(strict_types=1);

namespace App\Incident\Application;

final readonly class RevokeIngestKeyCommand
{
    public function __construct(
        public string $actorId,
        public string $organizationId,
        public string $projectId,
    ) {
    }
}
