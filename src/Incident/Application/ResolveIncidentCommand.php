<?php

declare(strict_types=1);

namespace App\Incident\Application;

final readonly class ResolveIncidentCommand
{
    public function __construct(
        public string $actorId,
        public string $organizationId,
        public string $incidentId,
        public ?string $resolution = null,
    ) {
    }
}
