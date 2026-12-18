<?php

declare(strict_types=1);

namespace App\Organization\Application;

final readonly class CreateOrganizationCommand
{
    public function __construct(
        public string $ownerId,
        public string $name,
        public string $slug,
    ) {
    }
}
