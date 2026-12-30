<?php

declare(strict_types=1);

namespace App\Incident\Domain;

use App\Organization\Domain\OrganizationId;

/**
 * Puerto de salida: guarda y recupera sugerencias (MongoDB). Toda lectura exige la organización.
 */
interface SolutionSuggestions
{
    /**
     * Reemplaza la sugerencia de la misma incidencia; si no hay, la crea.
     */
    public function save(SolutionSuggestion $suggestion): void;

    public function ofIncident(OrganizationId $organizationId, IncidentId $incidentId): ?SolutionSuggestion;
}
