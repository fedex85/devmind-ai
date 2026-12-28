<?php

declare(strict_types=1);

namespace App\Organization\Application;

use App\Identity\Domain\UserId;
use App\Identity\Domain\UserRepository;
use App\Organization\Domain\Membership;
use App\Organization\Domain\MembershipRepository;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;

/**
 * Caso de uso (query): miembros de una organización con su email. Requiere el permiso ManageMembers,
 * porque expone los emails de los demás usuarios.
 */
final readonly class ListMembersHandler
{
    public function __construct(
        private OrganizationAccess $access,
        private MembershipRepository $memberships,
        private UserRepository $users,
    ) {
    }

    /**
     * @return list<MemberView> ordenados por email
     */
    public function __invoke(ListMembersQuery $query): array
    {
        $organizationId = OrganizationId::fromString($query->organizationId);
        $this->access->assertCan($organizationId, UserId::fromString($query->actorId), Permission::ManageMembers);

        $memberships = $this->memberships->ofOrganization($organizationId);
        $users = $this->users->ofIds(array_map(static fn (Membership $membership): UserId => $membership->userId(), $memberships));

        $views = [];
        foreach ($memberships as $membership) {
            $user = $users[$membership->userId()->value] ?? null;
            if (null === $user) {
                // Sin claves foráneas entre agregados, una pertenencia huérfana se ignora en vez de romper la lista.
                continue;
            }

            $views[] = new MemberView($user->id(), $user->email(), $membership->role(), $membership->joinedAt());
        }

        usort($views, static fn (MemberView $a, MemberView $b): int => strcasecmp($a->email, $b->email));

        return $views;
    }
}
