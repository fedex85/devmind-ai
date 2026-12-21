<?php

declare(strict_types=1);

namespace App\Tests\Integration\Organization;

use App\Identity\Domain\UserId;
use App\Organization\Domain\AlreadyMember;
use App\Organization\Domain\Membership;
use App\Organization\Domain\MembershipId;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Organization\Infrastructure\Persistence\Doctrine\DoctrineMembershipRepository;
use App\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class DoctrineMembershipRepositoryTest extends IntegrationTestCase
{
    #[Test]
    public function aDuplicatedMembershipThatSlipsPastTheCheckIsReportedAsAlreadyMember(): void
    {
        $repository = new DoctrineMembershipRepository($this->entityManager);
        $organizationId = OrganizationId::generate();
        $userId = UserId::generate();
        $repository->save($this->membership($organizationId, $userId, Role::Developer));

        $this->expectException(AlreadyMember::class);

        $repository->save($this->membership($organizationId, $userId, Role::Admin));
    }

    #[Test]
    public function persistsAndReadsBackAMembershipWithItsRole(): void
    {
        $repository = new DoctrineMembershipRepository($this->entityManager);
        $organizationId = OrganizationId::generate();
        $userId = UserId::generate();
        $repository->save($this->membership($organizationId, $userId, Role::Developer));
        $this->entityManager->clear();

        $found = $repository->ofUser($organizationId, $userId) ?? self::fail('No se encontró la pertenencia.');

        self::assertSame(Role::Developer, $found->role());
        self::assertTrue($found->userId()->equals($userId));
    }

    #[Test]
    public function forUserReturnsOnlyTheMembershipsOfThatUserAcrossOrganizations(): void
    {
        $repository = new DoctrineMembershipRepository($this->entityManager);
        $ana = UserId::generate();
        $acme = OrganizationId::generate();
        $globex = OrganizationId::generate();
        $repository->save($this->membership($acme, $ana, Role::Admin));
        $repository->save($this->membership($globex, $ana, Role::Viewer));
        $repository->save($this->membership($acme, UserId::generate(), Role::Developer));
        $this->entityManager->clear();

        $found = $repository->forUser($ana);

        self::assertCount(2, $found);
        foreach ($found as $membership) {
            self::assertTrue($membership->userId()->equals($ana));
        }
        self::assertSame([], $repository->forUser(UserId::generate()));
    }

    #[Test]
    public function aMembershipIsNotVisibleFromAnotherOrganization(): void
    {
        $repository = new DoctrineMembershipRepository($this->entityManager);
        $acme = OrganizationId::generate();
        $userId = UserId::generate();
        $repository->save($this->membership($acme, $userId, Role::Admin));
        $this->entityManager->clear();

        self::assertNull($repository->ofUser(OrganizationId::generate(), $userId));
        self::assertSame([], $repository->ofOrganization(OrganizationId::generate()));
    }

    #[Test]
    public function changesToTheRoleArePersisted(): void
    {
        $repository = new DoctrineMembershipRepository($this->entityManager);
        $organizationId = OrganizationId::generate();
        $userId = UserId::generate();
        $repository->save($this->membership($organizationId, $userId, Role::Viewer));

        $membership = $repository->ofUser($organizationId, $userId) ?? self::fail('No se encontró la pertenencia.');
        $membership->changeRole(Role::Admin);
        $repository->save($membership);
        $this->entityManager->clear();

        $reloaded = $repository->ofUser($organizationId, $userId) ?? self::fail('No se encontró la pertenencia.');
        self::assertSame(Role::Admin, $reloaded->role());
    }

    #[Test]
    public function countsOnlyTheAdminsOfTheOrganization(): void
    {
        $repository = new DoctrineMembershipRepository($this->entityManager);
        $acme = OrganizationId::generate();
        $globex = OrganizationId::generate();
        $repository->save($this->membership($acme, UserId::generate(), Role::Admin));
        $repository->save($this->membership($acme, UserId::generate(), Role::Admin));
        $repository->save($this->membership($acme, UserId::generate(), Role::Viewer));
        $repository->save($this->membership($globex, UserId::generate(), Role::Admin));

        self::assertSame(2, $repository->countAdmins($acme));
        self::assertCount(3, $repository->ofOrganization($acme));
    }

    #[Test]
    public function removesAMembership(): void
    {
        $repository = new DoctrineMembershipRepository($this->entityManager);
        $organizationId = OrganizationId::generate();
        $userId = UserId::generate();
        $repository->save($this->membership($organizationId, $userId, Role::Developer));

        $membership = $repository->ofUser($organizationId, $userId) ?? self::fail('No se encontró la pertenencia.');
        $repository->remove($membership);
        $this->entityManager->clear();

        self::assertNull($repository->ofUser($organizationId, $userId));
    }

    private function membership(OrganizationId $organizationId, UserId $userId, Role $role): Membership
    {
        return Membership::join(MembershipId::generate(), $organizationId, $userId, $role, new \DateTimeImmutable('2026-12-18T10:00:00+00:00'));
    }
}
