<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Application;

use App\Organization\Application\ListMyOrganizationsHandler;
use App\Organization\Application\ListMyOrganizationsQuery;
use App\Organization\Domain\Membership;
use App\Organization\Domain\MembershipId;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Tests\Support\AccessFixture;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ListMyOrganizationsHandlerTest extends TestCase
{
    private AccessFixture $fixture;
    private ListMyOrganizationsHandler $handler;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->handler = new ListMyOrganizationsHandler($this->fixture->memberships, $this->fixture->organizations);
    }

    #[Test]
    public function listsTheOrganizationsOfTheUserWithItsRoleSortedByName(): void
    {
        $zeta = $this->fixture->organization('zeta');
        $acme = $this->fixture->organization('acme');
        $userId = $this->fixture->member($zeta, Role::Viewer);
        $this->fixture->memberships->save(Membership::join(MembershipId::generate(), $acme, $userId, Role::Admin, new \DateTimeImmutable()));

        $result = ($this->handler)(new ListMyOrganizationsQuery($userId->value));

        self::assertCount(2, $result);
        self::assertSame('Acme', $result[0]->name);
        self::assertSame('acme', $result[0]->slug);
        self::assertSame(Role::Admin, $result[0]->role);
        self::assertTrue($result[0]->id->equals($acme));
        self::assertSame('Zeta', $result[1]->name);
        self::assertSame(Role::Viewer, $result[1]->role);
    }

    #[Test]
    public function loadsAllTheOrganizationsInASingleQuery(): void
    {
        $acme = $this->fixture->organization('acme');
        $userId = $this->fixture->member($acme, Role::Admin);
        $this->fixture->memberships->save(Membership::join(MembershipId::generate(), $this->fixture->organization('globex'), $userId, Role::Viewer, new \DateTimeImmutable()));

        ($this->handler)(new ListMyOrganizationsQuery($userId->value));

        self::assertSame(0, $this->fixture->organizations->singleLookups);
    }

    #[Test]
    public function doesNotListOrganizationsOfOtherUsers(): void
    {
        $acme = $this->fixture->organization('acme');
        $globex = $this->fixture->organization('globex');
        $ana = $this->fixture->member($acme, Role::Developer);
        $this->fixture->member($globex, Role::Admin);

        $result = ($this->handler)(new ListMyOrganizationsQuery($ana->value));

        self::assertCount(1, $result);
        self::assertSame('acme', $result[0]->slug);
    }

    #[Test]
    public function aUserWithoutMembershipsGetsAnEmptyList(): void
    {
        $this->fixture->organization('acme');

        self::assertSame([], ($this->handler)(new ListMyOrganizationsQuery($this->fixture->user()->value)));
    }

    #[Test]
    public function ignoresMembershipsOfOrganizationsThatNoLongerExist(): void
    {
        $acme = $this->fixture->organization('acme');
        $userId = $this->fixture->member($acme, Role::Admin);
        $this->fixture->memberships->save(Membership::join(MembershipId::generate(), OrganizationId::generate(), $userId, Role::Viewer, new \DateTimeImmutable()));

        $result = ($this->handler)(new ListMyOrganizationsQuery($userId->value));

        self::assertCount(1, $result);
        self::assertSame('acme', $result[0]->slug);
    }
}
