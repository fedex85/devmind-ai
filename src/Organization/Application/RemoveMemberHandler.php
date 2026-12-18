<?php

declare(strict_types=1);

namespace App\Organization\Application;

use App\Identity\Domain\UserId;
use App\Organization\Domain\LastAdminRequired;
use App\Organization\Domain\MemberNotFound;
use App\Organization\Domain\MembershipRepository;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;

final readonly class RemoveMemberHandler
{
    public function __construct(
        private OrganizationAccess $access,
        private MembershipRepository $memberships,
    ) {
    }

    public function __invoke(RemoveMemberCommand $command): void
    {
        $organizationId = OrganizationId::fromString($command->organizationId);
        $this->access->assertCan($organizationId, UserId::fromString($command->actorId), Permission::ManageMembers);

        $membership = $this->memberships->ofUser($organizationId, UserId::fromString($command->userId)) ?? throw MemberNotFound::create();

        if ($membership->isAdmin() && $this->memberships->countAdmins($organizationId) <= 1) {
            throw LastAdminRequired::create();
        }

        $this->memberships->remove($membership);
    }
}
