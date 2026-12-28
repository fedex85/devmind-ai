<?php

declare(strict_types=1);

namespace App\Incident\Domain;

use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;

/**
 * Puerto de salida: cada aparición de un error, con su traza (MongoDB). Es la fuente del contador de una incidencia.
 */
interface ErrorOccurrences
{
    /**
     * Guardar dos veces el mismo evento no crea otra aparición.
     */
    public function save(OrganizationId $organizationId, ProjectId $projectId, Fingerprint $fingerprint, ErrorReport $report): void;

    public function count(OrganizationId $organizationId, ProjectId $projectId, Fingerprint $fingerprint): int;

    /**
     * @return list<ErrorReport> de la más reciente a la más antigua
     */
    public function latest(OrganizationId $organizationId, ProjectId $projectId, Fingerprint $fingerprint, int $limit): array;
}
