<?php

declare(strict_types=1);

namespace App\Organization\Domain;

use App\Identity\Domain\UserId;

/**
 * Puerto de salida de pertenencias. Multitenancy: toda lectura exige la organización.
 */
interface MembershipRepository
{
    public function save(Membership $membership): void;

    public function remove(Membership $membership): void;

    public function ofUser(OrganizationId $organizationId, UserId $userId): ?Membership;

    /**
     * @return list<Membership>
     */
    public function ofOrganization(OrganizationId $organizationId): array;

    public function countAdmins(OrganizationId $organizationId): int;

    /**
     * Única lectura que cruza organizaciones: devuelve solo las pertenencias del propio usuario.
     *
     * @return list<Membership> ordenadas por fecha de alta
     */
    public function forUser(UserId $userId): array;
}
