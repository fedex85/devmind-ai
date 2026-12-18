<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Organization\Application\OrganizationAccess;
use App\Organization\Domain\Membership;
use App\Organization\Domain\MembershipId;
use App\Organization\Domain\Organization;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;

/**
 * Escenario en memoria para probar casos de uso con usuarios, organizaciones y pertenencias.
 */
final class AccessFixture
{
    public readonly InMemoryUserRepository $users;
    public readonly InMemoryOrganizationRepository $organizations;
    public readonly InMemoryMembershipRepository $memberships;

    public function __construct()
    {
        $this->users = new InMemoryUserRepository();
        $this->organizations = new InMemoryOrganizationRepository();
        $this->memberships = new InMemoryMembershipRepository();
    }

    public function organization(string $slug = 'acme'): OrganizationId
    {
        $id = OrganizationId::generate();
        $this->organizations->save(Organization::create($id, ucfirst($slug), $slug, new \DateTimeImmutable()));

        return $id;
    }

    /** Usuario registrado que no pertenece a ninguna organización. */
    public function user(): UserId
    {
        $id = UserId::generate();
        $this->users->save(User::register($id, $id->value.'@example.com', 'hash', new \DateTimeImmutable()));

        return $id;
    }

    public function member(OrganizationId $organizationId, Role $role): UserId
    {
        $userId = $this->user();
        $this->memberships->save(Membership::join(MembershipId::generate(), $organizationId, $userId, $role, new \DateTimeImmutable()));

        return $userId;
    }

    public function access(): OrganizationAccess
    {
        return new OrganizationAccess($this->memberships);
    }
}
