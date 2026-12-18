<?php

declare(strict_types=1);

namespace App\Project\Application;

final readonly class RegisterProjectCommand
{
    public function __construct(
        public string $actorId,
        public string $organizationId,
        public string $name,
        public string $repositoryUrl,
    ) {
    }
}
