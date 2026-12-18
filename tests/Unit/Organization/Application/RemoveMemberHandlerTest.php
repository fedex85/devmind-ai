<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Application;

use App\Organization\Application\RemoveMemberCommand;
use App\Organization\Application\RemoveMemberHandler;
use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\LastAdminRequired;
use App\Organization\Domain\MemberNotFound;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Tests\Support\AccessFixture;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RemoveMemberHandlerTest extends TestCase
{
    private AccessFixture $fixture;
    private OrganizationId $organizationId;
    private RemoveMemberHandler $handler;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->organizationId = $this->fixture->organization();
        $this->handler = new RemoveMemberHandler($this->fixture->access(), $this->fixture->memberships);
    }

    #[Test]
    public function anAdminRemovesAMember(): void
    {
        $admin = $this->fixture->member($this->organizationId, Role::Admin);
        $developer = $this->fixture->member($this->organizationId, Role::Developer);

        ($this->handler)(new RemoveMemberCommand($admin->value, $this->organizationId->value, $developer->value));

        self::assertNull($this->fixture->memberships->ofUser($this->organizationId, $developer));
    }

    #[Test]
    public function theLastAdminCannotBeRemoved(): void
    {
        $admin = $this->fixture->member($this->organizationId, Role::Admin);
        $this->fixture->member($this->organizationId, Role::Developer);

        $this->expectException(LastAdminRequired::class);

        ($this->handler)(new RemoveMemberCommand($admin->value, $this->organizationId->value, $admin->value));
    }

    #[Test]
    public function anAdminCanLeaveWhenAnotherAdminRemains(): void
    {
        $first = $this->fixture->member($this->organizationId, Role::Admin);
        $this->fixture->member($this->organizationId, Role::Admin);

        ($this->handler)(new RemoveMemberCommand($first->value, $this->organizationId->value, $first->value));

        self::assertNull($this->fixture->memberships->ofUser($this->organizationId, $first));
        self::assertSame(1, $this->fixture->memberships->countAdmins($this->organizationId));
    }

    #[Test]
    public function aViewerCannotRemoveMembers(): void
    {
        $viewer = $this->fixture->member($this->organizationId, Role::Viewer);
        $developer = $this->fixture->member($this->organizationId, Role::Developer);

        $this->expectException(AccessDenied::class);

        ($this->handler)(new RemoveMemberCommand($viewer->value, $this->organizationId->value, $developer->value));
    }

    #[Test]
    public function failsWhenTheTargetIsNotAMember(): void
    {
        $admin = $this->fixture->member($this->organizationId, Role::Admin);

        $this->expectException(MemberNotFound::class);

        ($this->handler)(new RemoveMemberCommand($admin->value, $this->organizationId->value, $this->fixture->user()->value));
    }
}
