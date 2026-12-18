<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Application;

use App\Identity\Domain\UserId;
use App\Identity\Domain\UserNotFound;
use App\Organization\Application\CreateOrganizationCommand;
use App\Organization\Application\CreateOrganizationHandler;
use App\Organization\Domain\OrganizationAlreadyExists;
use App\Organization\Domain\Role;
use App\Tests\Support\AccessFixture;
use App\Tests\Support\FixedClock;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CreateOrganizationHandlerTest extends TestCase
{
    private AccessFixture $fixture;
    private CreateOrganizationHandler $handler;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->handler = new CreateOrganizationHandler(
            $this->fixture->organizations,
            $this->fixture->users,
            $this->fixture->memberships,
            new FixedClock(),
        );
    }

    #[Test]
    public function createsAndPersistsTheOrganization(): void
    {
        $owner = $this->fixture->user();

        $id = ($this->handler)(new CreateOrganizationCommand($owner->value, 'Acme Corp', 'acme-corp'));

        $saved = $this->fixture->organizations->ofId($id) ?? self::fail('La organización no se guardó.');
        self::assertSame('Acme Corp', $saved->name());
        self::assertSame('acme-corp', $saved->slug());
        self::assertEquals((new FixedClock())->now(), $saved->createdAt());
    }

    #[Test]
    public function theCreatorBecomesTheFirstAdmin(): void
    {
        $owner = $this->fixture->user();

        $id = ($this->handler)(new CreateOrganizationCommand($owner->value, 'Acme Corp', 'acme-corp'));

        $membership = $this->fixture->memberships->ofUser($id, $owner) ?? self::fail('El creador no es miembro.');
        self::assertSame(Role::Admin, $membership->role());
        self::assertSame(1, $this->fixture->memberships->countAdmins($id));
    }

    #[Test]
    public function aNonExistentOwnerCannotCreateOrganizations(): void
    {
        $this->expectException(UserNotFound::class);

        ($this->handler)(new CreateOrganizationCommand(UserId::generate()->value, 'Acme Corp', 'acme-corp'));
    }

    #[Test]
    public function rejectsADuplicatedSlug(): void
    {
        $owner = $this->fixture->user();
        ($this->handler)(new CreateOrganizationCommand($owner->value, 'Acme Corp', 'acme-corp'));

        $this->expectException(OrganizationAlreadyExists::class);

        ($this->handler)(new CreateOrganizationCommand($owner->value, 'Otra Acme', 'acme-corp'));
    }
}
