<?php

declare(strict_types=1);

namespace App\Incident\Domain;

use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;

/**
 * Puerto de salida de persistencia de incidencias (PostgreSQL). Toda lectura exige la organización.
 */
interface IncidentRepository
{
    /**
     * @throws IncidentAlreadyExists si otro proceso acaba de abrir una incidencia con la misma huella
     */
    public function save(Incident $incident): void;

    public function ofId(OrganizationId $organizationId, IncidentId $id): ?Incident;

    /**
     * @return list<Incident> las abiertas primero y, dentro de cada estado, por última aparición
     */
    public function ofOrganization(OrganizationId $organizationId, ?IncidentStatus $status, ?ProjectId $projectId, int $limit): array;

    /**
     * @return list<Incident> resueltas y con nota, de la misma organización y clase de excepción, las más recientes primero
     */
    public function solvedLike(Incident $incident, int $limit): array;

    /**
     * Busca la incidencia y la bloquea para que nadie más la modifique a la vez. Solo dentro de una transacción.
     */
    public function lockByFingerprint(OrganizationId $organizationId, ProjectId $projectId, Fingerprint $fingerprint): ?Incident;
}
