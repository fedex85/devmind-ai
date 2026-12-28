<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Identity\Domain\UserId;
use App\Organization\Domain\Membership;
use App\Organization\Domain\MembershipRepository;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;

final class InMemoryMembershipRepository implements MembershipRepository
{
    /** @var array<string, Membership> */
    private array $memberships = [];

    public function save(Membership $membership): void
    {
        $this->memberships[$membership->id()->value] = $membership;
    }

    public function remove(Membership $membership): void
    {
        unset($this->memberships[$membership->id()->value]);
    }

    public function ofUser(OrganizationId $organizationId, UserId $userId): ?Membership
    {
        foreach ($this->memberships as $membership) {
            if ($membership->organizationId()->equals($organizationId) && $membership->userId()->equals($userId)) {
                return $membership;
            }
        }

        return null;
    }

    public function ofOrganization(OrganizationId $organizationId): array
    {
        return array_values(array_filter(
            $this->memberships,
            static fn (Membership $membership): bool => $membership->organizationId()->equals($organizationId),
        ));
    }

    public function forUser(UserId $userId): array
    {
        return array_values(array_filter(
            $this->memberships,
            static fn (Membership $membership): bool => $membership->userId()->equals($userId),
        ));
    }

    public function countAdmins(OrganizationId $organizationId): int
    {
        return \count(array_filter(
            $this->ofOrganization($organizationId),
            static fn (Membership $membership): bool => Role::Admin === $membership->role(),
        ));
    }
}
