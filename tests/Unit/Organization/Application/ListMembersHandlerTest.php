<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Application;

use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Organization\Application\ListMembersHandler;
use App\Organization\Application\ListMembersQuery;
use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\Membership;
use App\Organization\Domain\MembershipId;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Tests\Support\AccessFixture;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ListMembersHandlerTest extends TestCase
{
    private AccessFixture $fixture;
    private ListMembersHandler $handler;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->handler = new ListMembersHandler($this->fixture->access(), $this->fixture->memberships, $this->fixture->users);
    }

    #[Test]
    public function anAdminListsTheMembersOfItsOrganizationSortedByEmail(): void
    {
        $acme = $this->fixture->organization('acme');
        $globex = $this->fixture->organization('globex');
        $zeta = $this->memberWithEmail($acme, 'zeta@example.com', Role::Viewer);
        $ana = $this->memberWithEmail($acme, 'ana@example.com', Role::Admin);
        $this->memberWithEmail($globex, 'otro@example.com', Role::Admin);

        $members = ($this->handler)(new ListMembersQuery($ana->value, $acme->value));

        self::assertCount(2, $members);
        self::assertSame('ana@example.com', $members[0]->email);
        self::assertSame(Role::Admin, $members[0]->role);
        self::assertTrue($members[0]->userId->equals($ana));
        self::assertSame('zeta@example.com', $members[1]->email);
        self::assertSame(Role::Viewer, $members[1]->role);
        self::assertTrue($members[1]->userId->equals($zeta));
    }

    #[Test]
    public function developersAndViewersCannotListMembers(): void
    {
        $acme = $this->fixture->organization('acme');

        foreach ([Role::Developer, Role::Viewer] as $role) {
            try {
                ($this->handler)(new ListMembersQuery($this->fixture->member($acme, $role)->value, $acme->value));
                self::fail('Debía denegarse el acceso a '.$role->value);
            } catch (AccessDenied) {
            }
        }

        $this->addToAssertionCount(2);
    }

    #[Test]
    public function aStrangerAndAMemberOfAnotherOrganizationAreDenied(): void
    {
        $acme = $this->fixture->organization('acme');
        $globex = $this->fixture->organization('globex');
        $adminOfGlobex = $this->fixture->member($globex, Role::Admin);

        foreach ([$this->fixture->user(), $adminOfGlobex] as $actor) {
            try {
                ($this->handler)(new ListMembersQuery($actor->value, $acme->value));
                self::fail('Debía denegarse el acceso.');
            } catch (AccessDenied) {
            }
        }

        $this->addToAssertionCount(2);
    }

    #[Test]
    public function ignoresMembershipsOfUsersThatNoLongerExist(): void
    {
        $acme = $this->fixture->organization('acme');
        $admin = $this->fixture->member($acme, Role::Admin);
        $this->fixture->memberships->save(Membership::join(MembershipId::generate(), $acme, UserId::generate(), Role::Viewer, new \DateTimeImmutable()));

        $members = ($this->handler)(new ListMembersQuery($admin->value, $acme->value));

        self::assertCount(1, $members);
    }

    #[Test]
    public function loadsAllTheUsersInASingleQuery(): void
    {
        $acme = $this->fixture->organization('acme');
        $admin = $this->fixture->member($acme, Role::Admin);
        $this->fixture->member($acme, Role::Viewer);

        ($this->handler)(new ListMembersQuery($admin->value, $acme->value));

        self::assertSame(0, $this->fixture->users->singleLookups);
    }

    private function memberWithEmail(OrganizationId $organizationId, string $email, Role $role): UserId
    {
        $id = UserId::generate();
        $this->fixture->users->save(User::register($id, $email, 'hash', new \DateTimeImmutable()));
        $this->fixture->memberships->save(Membership::join(MembershipId::generate(), $organizationId, $id, $role, new \DateTimeImmutable()));

        return $id;
    }
}
