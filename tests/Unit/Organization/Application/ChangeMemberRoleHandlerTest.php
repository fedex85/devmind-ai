<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Application;

use App\Organization\Application\ChangeMemberRoleCommand;
use App\Organization\Application\ChangeMemberRoleHandler;
use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\LastAdminRequired;
use App\Organization\Domain\MemberNotFound;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Tests\Support\AccessFixture;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ChangeMemberRoleHandlerTest extends TestCase
{
    private AccessFixture $fixture;
    private OrganizationId $organizationId;
    private ChangeMemberRoleHandler $handler;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->organizationId = $this->fixture->organization();
        $this->handler = new ChangeMemberRoleHandler($this->fixture->access(), $this->fixture->memberships);
    }

    #[Test]
    public function anAdminChangesTheRoleOfAMember(): void
    {
        $admin = $this->fixture->member($this->organizationId, Role::Admin);
        $viewer = $this->fixture->member($this->organizationId, Role::Viewer);

        ($this->handler)(new ChangeMemberRoleCommand($admin->value, $this->organizationId->value, $viewer->value, 'developer'));

        $membership = $this->fixture->memberships->ofUser($this->organizationId, $viewer) ?? self::fail('El miembro desapareció.');
        self::assertSame(Role::Developer, $membership->role());
    }

    #[Test]
    public function theLastAdminCannotBeDemoted(): void
    {
        $admin = $this->fixture->member($this->organizationId, Role::Admin);

        $this->expectException(LastAdminRequired::class);

        ($this->handler)(new ChangeMemberRoleCommand($admin->value, $this->organizationId->value, $admin->value, 'viewer'));
    }

    #[Test]
    public function anAdminCanBeDemotedWhenAnotherAdminRemains(): void
    {
        $first = $this->fixture->member($this->organizationId, Role::Admin);
        $second = $this->fixture->member($this->organizationId, Role::Admin);

        ($this->handler)(new ChangeMemberRoleCommand($first->value, $this->organizationId->value, $second->value, 'viewer'));

        self::assertSame(1, $this->fixture->memberships->countAdmins($this->organizationId));
    }

    #[Test]
    public function aDeveloperCannotChangeRoles(): void
    {
        $developer = $this->fixture->member($this->organizationId, Role::Developer);
        $viewer = $this->fixture->member($this->organizationId, Role::Viewer);

        $this->expectException(AccessDenied::class);

        ($this->handler)(new ChangeMemberRoleCommand($developer->value, $this->organizationId->value, $viewer->value, 'admin'));
    }

    #[Test]
    public function failsWhenTheTargetIsNotAMember(): void
    {
        $admin = $this->fixture->member($this->organizationId, Role::Admin);

        $this->expectException(MemberNotFound::class);

        ($this->handler)(new ChangeMemberRoleCommand($admin->value, $this->organizationId->value, $this->fixture->user()->value, 'viewer'));
    }
}
