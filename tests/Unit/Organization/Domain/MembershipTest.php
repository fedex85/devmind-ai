<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Domain;

use App\Identity\Domain\UserId;
use App\Organization\Domain\Membership;
use App\Organization\Domain\MembershipId;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MembershipTest extends TestCase
{
    #[Test]
    public function aUserJoinsAnOrganizationWithARole(): void
    {
        $organizationId = OrganizationId::generate();
        $userId = UserId::generate();
        $joinedAt = new \DateTimeImmutable('2026-12-18T10:00:00+00:00');

        $membership = Membership::join(MembershipId::generate(), $organizationId, $userId, Role::Developer, $joinedAt);

        self::assertTrue($membership->organizationId()->equals($organizationId));
        self::assertTrue($membership->userId()->equals($userId));
        self::assertSame(Role::Developer, $membership->role());
        self::assertSame($joinedAt, $membership->joinedAt());
        self::assertFalse($membership->isAdmin());
    }

    #[Test]
    public function theRoleCanBeChanged(): void
    {
        $membership = Membership::join(MembershipId::generate(), OrganizationId::generate(), UserId::generate(), Role::Viewer, new \DateTimeImmutable());

        $membership->changeRole(Role::Admin);

        self::assertSame(Role::Admin, $membership->role());
        self::assertTrue($membership->isAdmin());
    }
}
