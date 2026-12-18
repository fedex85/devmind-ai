<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Application;

use App\Identity\Domain\UserId;
use App\Identity\Domain\UserNotFound;
use App\Organization\Application\AddMemberCommand;
use App\Organization\Application\AddMemberHandler;
use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\AlreadyMember;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Tests\Support\AccessFixture;
use App\Tests\Support\FixedClock;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AddMemberHandlerTest extends TestCase
{
    private AccessFixture $fixture;
    private OrganizationId $organizationId;
    private AddMemberHandler $handler;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->organizationId = $this->fixture->organization();
        $this->handler = new AddMemberHandler($this->fixture->access(), $this->fixture->users, $this->fixture->memberships, new FixedClock());
    }

    #[Test]
    public function anAdminAddsAMemberWithTheRequestedRole(): void
    {
        $admin = $this->fixture->member($this->organizationId, Role::Admin);
        $newcomer = $this->fixture->user();

        ($this->handler)(new AddMemberCommand($admin->value, $this->organizationId->value, $newcomer->value, 'developer'));

        $membership = $this->fixture->memberships->ofUser($this->organizationId, $newcomer) ?? self::fail('No se añadió el miembro.');
        self::assertSame(Role::Developer, $membership->role());
    }

    #[Test]
    public function aDeveloperCannotAddMembers(): void
    {
        $developer = $this->fixture->member($this->organizationId, Role::Developer);
        $newcomer = $this->fixture->user();

        $this->expectException(AccessDenied::class);

        ($this->handler)(new AddMemberCommand($developer->value, $this->organizationId->value, $newcomer->value, 'viewer'));
    }

    #[Test]
    public function aStrangerCannotAddThemselvesToAnOrganization(): void
    {
        $this->fixture->member($this->organizationId, Role::Admin);
        $stranger = $this->fixture->user();

        $this->expectException(AccessDenied::class);

        ($this->handler)(new AddMemberCommand($stranger->value, $this->organizationId->value, $stranger->value, 'admin'));
    }

    #[Test]
    public function failsWhenTheUserToAddDoesNotExist(): void
    {
        $admin = $this->fixture->member($this->organizationId, Role::Admin);

        $this->expectException(UserNotFound::class);

        ($this->handler)(new AddMemberCommand($admin->value, $this->organizationId->value, UserId::generate()->value, 'viewer'));
    }

    #[Test]
    public function failsWhenTheUserIsAlreadyAMember(): void
    {
        $admin = $this->fixture->member($this->organizationId, Role::Admin);
        $existing = $this->fixture->member($this->organizationId, Role::Viewer);

        $this->expectException(AlreadyMember::class);

        ($this->handler)(new AddMemberCommand($admin->value, $this->organizationId->value, $existing->value, 'developer'));
    }

    #[Test]
    public function rejectsAnUnknownRole(): void
    {
        $admin = $this->fixture->member($this->organizationId, Role::Admin);
        $newcomer = $this->fixture->user();

        $this->expectException(\InvalidArgumentException::class);

        ($this->handler)(new AddMemberCommand($admin->value, $this->organizationId->value, $newcomer->value, 'superusuario'));
    }
}
