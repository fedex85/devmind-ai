<?php

declare(strict_types=1);

namespace App\Organization\Application;

final readonly class ChangeMemberRoleCommand
{
    public function __construct(
        public string $actorId,
        public string $organizationId,
        public string $userId,
        public string $role,
    ) {
    }
}
