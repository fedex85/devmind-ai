<?php

declare(strict_types=1);

namespace App\Incident\Application;

final readonly class RequestSuggestionCommand
{
    public function __construct(
        public string $actorId,
        public string $organizationId,
        public string $incidentId,
    ) {
    }
}
