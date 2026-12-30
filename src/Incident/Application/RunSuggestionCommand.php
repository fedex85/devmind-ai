<?php

declare(strict_types=1);

namespace App\Incident\Application;

final readonly class RunSuggestionCommand
{
    public function __construct(
        public string $organizationId,
        public string $incidentId,
        public int $attempt,
    ) {
    }
}
