<?php

declare(strict_types=1);

namespace App\Organization\Application;

use App\Identity\Domain\UserId;
use App\Identity\Domain\UserNotFound;
use App\Identity\Domain\UserRepository;
use App\Organization\Domain\AlreadyMember;
use App\Organization\Domain\Membership;
use App\Organization\Domain\MembershipId;
use App\Organization\Domain\MembershipRepository;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;
use App\Organization\Domain\Role;
use App\Shared\Domain\Clock;

final readonly class AddMemberHandler
{
    public function __construct(
        private OrganizationAccess $access,
        private UserRepository $users,
        private MembershipRepository $memberships,
        private Clock $clock,
    ) {
    }

    public function __invoke(AddMemberCommand $command): void
    {
        $organizationId = OrganizationId::fromString($command->organizationId);
        $this->access->assertCan($organizationId, UserId::fromString($command->actorId), Permission::ManageMembers);

        $role = Role::tryFrom($command->role) ?? throw new \InvalidArgumentException('El rol no es válido.');
        $userId = UserId::fromString($command->userId);

        if (null === $this->users->ofId($userId)) {
            throw UserNotFound::withId($userId);
        }

        if (null !== $this->memberships->ofUser($organizationId, $userId)) {
            throw AlreadyMember::create();
        }

        $this->memberships->save(Membership::join(MembershipId::generate(), $organizationId, $userId, $role, $this->clock->now()));
    }
}
