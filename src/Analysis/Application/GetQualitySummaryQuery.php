<?php

declare(strict_types=1);

namespace App\Analysis\Application;

final readonly class GetQualitySummaryQuery
{
    public function __construct(
        public string $actorId,
        public string $organizationId,
    ) {
    }
}
