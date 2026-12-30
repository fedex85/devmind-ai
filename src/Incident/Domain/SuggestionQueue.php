<?php

declare(strict_types=1);

namespace App\Incident\Domain;

use App\Organization\Domain\OrganizationId;

/**
 * Puerto de salida: encola una sugerencia para que la prepare un worker.
 */
interface SuggestionQueue
{
    /**
     * @throws SuggestionNotQueued si la cola no está disponible
     */
    public function enqueue(OrganizationId $organizationId, IncidentId $incidentId, int $attempt = 1, int $delaySeconds = 0): void;
}
