<?php

declare(strict_types=1);

namespace App\Organization\Domain;

use App\Identity\Domain\UserId;

/**
 * Pertenencia de un usuario a una organización con un rol. Referencia a organización y usuario solo por id.
 * Un usuario puede pertenecer a varias organizaciones, con un rol distinto en cada una.
 *
 * No es `final`: Doctrine genera proxies que extienden la entidad.
 */
class Membership
{
    private function __construct(
        private MembershipId $id,
        private OrganizationId $organizationId,
        private UserId $userId,
        private Role $role,
        private \DateTimeImmutable $joinedAt,
    ) {
    }

    public static function join(MembershipId $id, OrganizationId $organizationId, UserId $userId, Role $role, \DateTimeImmutable $joinedAt): self
    {
        return new self($id, $organizationId, $userId, $role, $joinedAt);
    }

    public function changeRole(Role $role): void
    {
        $this->role = $role;
    }

    public function isAdmin(): bool
    {
        return Role::Admin === $this->role;
    }

    public function id(): MembershipId
    {
        return $this->id;
    }

    public function organizationId(): OrganizationId
    {
        return $this->organizationId;
    }

    public function userId(): UserId
    {
        return $this->userId;
    }

    public function role(): Role
    {
        return $this->role;
    }

    public function joinedAt(): \DateTimeImmutable
    {
        return $this->joinedAt;
    }
}
