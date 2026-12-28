<?php

declare(strict_types=1);

namespace App\Project\Application;

final readonly class GetOrganizationDashboardQuery
{
    public function __construct(
        public string $actorId,
        public string $organizationId,
    ) {
    }
}
