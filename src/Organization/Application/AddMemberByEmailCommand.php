<?php

declare(strict_types=1);

namespace App\Organization\Application;

final readonly class AddMemberByEmailCommand
{
    public function __construct(
        public string $actorId,
        public string $organizationId,
        public string $email,
        public string $role,
    ) {
    }
}
