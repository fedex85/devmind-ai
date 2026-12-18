<?php

declare(strict_types=1);

namespace App\Organization\Domain;

/**
 * Puerto de salida de persistencia de organizaciones.
 */
interface OrganizationRepository
{
    public function save(Organization $organization): void;

    public function ofId(OrganizationId $id): ?Organization;

    public function ofSlug(string $slug): ?Organization;
}
