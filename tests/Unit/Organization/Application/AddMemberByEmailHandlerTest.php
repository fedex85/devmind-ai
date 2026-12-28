<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Application;

use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Identity\Domain\UserNotFound;
use App\Organization\Application\AddMemberByEmailCommand;
use App\Organization\Application\AddMemberByEmailHandler;
use App\Organization\Application\AddMemberHandler;
use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\AlreadyMember;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Tests\Support\AccessFixture;
use App\Tests\Support\FixedClock;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AddMemberByEmailHandlerTest extends TestCase
{
    private AccessFixture $fixture;
    private OrganizationId $organizationId;
    private AddMemberByEmailHandler $handler;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->organizationId = $this->fixture->organization();
        $this->handler = new AddMemberByEmailHandler(
            $this->fixture->access(),
            $this->fixture->users,
            new AddMemberHandler($this->fixture->access(), $this->fixture->users, $this->fixture->memberships, new FixedClock()),
        );
    }

    #[Test]
    public function anAdminAddsAnExistingUserByEmailIgnoringCaseAndSpaces(): void
    {
        $admin = $this->fixture->member($this->organizationId, Role::Admin);
        $newcomer = $this->registeredUser('nueva@example.com');

        ($this->handler)(new AddMemberByEmailCommand($admin->value, $this->organizationId->value, '  Nueva@Example.COM ', 'developer'));

        $membership = $this->fixture->memberships->ofUser($this->organizationId, $newcomer) ?? self::fail('No se añadió el miembro.');
        self::assertSame(Role::Developer, $membership->role());
    }

    #[Test]
    public function anUnknownEmailIsReported(): void
    {
        $admin = $this->fixture->member($this->organizationId, Role::Admin);

        $this->expectException(UserNotFound::class);

        ($this->handler)(new AddMemberByEmailCommand($admin->value, $this->organizationId->value, 'nadie@example.com', 'viewer'));
    }

    #[Test]
    public function aNonAdminIsDeniedBeforeAnyEmailLookupSoItLearnsNothingAboutUsers(): void
    {
        $developer = $this->fixture->member($this->organizationId, Role::Developer);
        $this->registeredUser('existe@example.com');

        foreach (['existe@example.com', 'nadie@example.com'] as $email) {
            try {
                ($this->handler)(new AddMemberByEmailCommand($developer->value, $this->organizationId->value, $email, 'viewer'));
                self::fail('Debía denegarse el acceso.');
            } catch (AccessDenied) {
                // Misma respuesta exista o no el email.
            }
        }

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function aStrangerIsDenied(): void
    {
        $this->fixture->member($this->organizationId, Role::Admin);

        $this->expectException(AccessDenied::class);

        ($this->handler)(new AddMemberByEmailCommand($this->fixture->user()->value, $this->organizationId->value, 'x@example.com', 'viewer'));
    }

    #[Test]
    public function anInvalidEmailIsRejected(): void
    {
        $admin = $this->fixture->member($this->organizationId, Role::Admin);

        $this->expectException(\InvalidArgumentException::class);

        ($this->handler)(new AddMemberByEmailCommand($admin->value, $this->organizationId->value, 'no-es-un-email', 'viewer'));
    }

    #[Test]
    public function anInvalidRoleIsRejected(): void
    {
        $admin = $this->fixture->member($this->organizationId, Role::Admin);
        $this->registeredUser('nueva@example.com');

        $this->expectException(\InvalidArgumentException::class);

        ($this->handler)(new AddMemberByEmailCommand($admin->value, $this->organizationId->value, 'nueva@example.com', 'superadmin'));
    }

    #[Test]
    public function anExistingMemberCannotBeAddedTwice(): void
    {
        $admin = $this->fixture->member($this->organizationId, Role::Admin);
        $member = $this->registeredUser('ya@example.com');
        ($this->handler)(new AddMemberByEmailCommand($admin->value, $this->organizationId->value, 'ya@example.com', 'viewer'));
        self::assertNotNull($this->fixture->memberships->ofUser($this->organizationId, $member));

        $this->expectException(AlreadyMember::class);

        ($this->handler)(new AddMemberByEmailCommand($admin->value, $this->organizationId->value, 'ya@example.com', 'viewer'));
    }

    private function registeredUser(string $email): UserId
    {
        $id = UserId::generate();
        $this->fixture->users->save(User::register($id, $email, 'hash', new \DateTimeImmutable()));

        return $id;
    }
}
