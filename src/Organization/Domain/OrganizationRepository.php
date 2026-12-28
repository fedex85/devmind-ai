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

    /**
     * Busca de una vez las organizaciones pedidos; los que no existen se omiten.
     *
     * @param list<OrganizationId> $ids
     *
     * @return array<string, Organization> indexado por el valor del identificador
     */
    public function ofIds(array $ids): array;

    public function ofSlug(string $slug): ?Organization;
}
