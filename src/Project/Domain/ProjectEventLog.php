<?php

declare(strict_types=1);

namespace App\Project\Domain;

use App\Organization\Domain\OrganizationId;

/**
 * Puerto de salida del histórico de eventos de proyecto (MongoDB).
 */
interface ProjectEventLog
{
    public function record(ProjectEvent $event): void;

    /**
     * @return list<ProjectEvent> ordenados por fecha ascendente
     */
    public function forProject(OrganizationId $organizationId, ProjectId $projectId): array;

    /**
     * Actividad reciente de toda la organización, para el dashboard.
     *
     * @return list<ProjectEvent> los más recientes primero, como máximo `$limit`
     */
    public function recentForOrganization(OrganizationId $organizationId, int $limit): array;
}
