<?php

declare(strict_types=1);

namespace App\Project\Domain;

use App\Organization\Domain\OrganizationId;

/**
 * Puerto de salida de persistencia de proyectos (PostgreSQL).
 *
 * Multitenancy: toda lectura exige la organización. No existe un `ofId()` sin tenant, de modo que
 * es imposible, por construcción, leer un proyecto de otra organización.
 */
interface ProjectRepository
{
    public function save(Project $project): void;

    public function ofId(OrganizationId $organizationId, ProjectId $id): ?Project;

    /**
     * @return list<Project>
     */
    public function ofOrganization(OrganizationId $organizationId): array;

    public function existsWithName(OrganizationId $organizationId, string $name): bool;
}
