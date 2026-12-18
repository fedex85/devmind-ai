<?php

declare(strict_types=1);

namespace App\Organization\Application;

use App\Identity\Domain\UserId;
use App\Organization\Domain\LastAdminRequired;
use App\Organization\Domain\MemberNotFound;
use App\Organization\Domain\MembershipRepository;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;
use App\Organization\Domain\Role;

final readonly class ChangeMemberRoleHandler
{
    public function __construct(
        private OrganizationAccess $access,
        private MembershipRepository $memberships,
    ) {
    }

    public function __invoke(ChangeMemberRoleCommand $command): void
    {
        $organizationId = OrganizationId::fromString($command->organizationId);
        $this->access->assertCan($organizationId, UserId::fromString($command->actorId), Permission::ManageMembers);

        $role = Role::tryFrom($command->role) ?? throw new \InvalidArgumentException('El rol no es válido.');
        $membership = $this->memberships->ofUser($organizationId, UserId::fromString($command->userId)) ?? throw MemberNotFound::create();

        // Degradar al último administrador dejaría la organización sin nadie que la gestione.
        // Nota: la comprobación no es atómica; con concurrencia alta habría que bloquear la fila (ver ADR 0004).
        if ($membership->isAdmin() && Role::Admin !== $role && $this->memberships->countAdmins($organizationId) <= 1) {
            throw LastAdminRequired::create();
        }

        $membership->changeRole($role);
        $this->memberships->save($membership);
    }
}
