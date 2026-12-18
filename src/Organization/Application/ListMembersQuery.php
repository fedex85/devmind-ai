<?php

declare(strict_types=1);

namespace App\Organization\Application;

final readonly class ListMembersQuery
{
    public function __construct(
        public string $actorId,
        public string $organizationId,
    ) {
    }
}
