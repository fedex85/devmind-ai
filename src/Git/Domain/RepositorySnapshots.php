<?php

declare(strict_types=1);

namespace App\Git\Domain;

use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;

/**
 * Puerto de salida: guarda y recupera la foto de un repositorio. Toda lectura exige la organización.
 */
interface RepositorySnapshots
{
    /**
     * Reemplaza la foto existente del mismo proyecto y organización; si no hay, la crea.
     */
    public function save(RepositorySnapshot $snapshot): void;

    public function ofProject(OrganizationId $organizationId, ProjectId $projectId): ?RepositorySnapshot;

    /**
     * Todas las fotos de los proyectos de la organización, sin un orden concreto.
     *
     * @return list<RepositorySnapshot>
     */
    public function ofOrganization(OrganizationId $organizationId): array;
}
