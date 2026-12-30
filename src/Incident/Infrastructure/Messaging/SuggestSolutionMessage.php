<?php

declare(strict_types=1);

namespace App\Incident\Infrastructure\Messaging;

/**
 * Mensaje de la cola `async`: solo identificadores.
 */
final readonly class SuggestSolutionMessage
{
    public function __construct(
        public string $organizationId,
        public string $incidentId,
        public int $attempt,
    ) {
    }
}
