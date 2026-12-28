<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Infrastructure\Console;

use App\Identity\Application\RegisterUserHandler;
use App\Organization\Application\CreateOrganizationHandler;
use App\Organization\Domain\Role;
use App\Organization\Infrastructure\Console\CreateUserConsoleCommand;
use App\Tests\Support\FakePasswordHasher;
use App\Tests\Support\FixedClock;
use App\Tests\Support\InMemoryMembershipRepository;
use App\Tests\Support\InMemoryOrganizationRepository;
use App\Tests\Support\InMemoryUserRepository;
use App\Tests\Support\RecordingTransactionManager;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class CreateUserConsoleCommandTest extends TestCase
{
    private const PASSWORD = 'una contraseña larga y segura';

    private InMemoryUserRepository $users;
    private InMemoryOrganizationRepository $organizations;
    private InMemoryMembershipRepository $memberships;
    private RecordingTransactionManager $transactions;
    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->organizations = new InMemoryOrganizationRepository();
        $this->memberships = new InMemoryMembershipRepository();
        $clock = new FixedClock();
        $this->transactions = new RecordingTransactionManager();

        $command = new CreateUserConsoleCommand(
            new RegisterUserHandler($this->users, new FakePasswordHasher(), $clock),
            new CreateOrganizationHandler($this->organizations, $this->users, $this->memberships, $clock, $this->transactions),
            $this->organizations,
            $this->transactions,
        );
        $this->tester = new CommandTester($command);
    }

    #[Test]
    public function createsTheUserStoringOnlyTheHashOfThePassword(): void
    {
        $this->tester->setInputs([self::PASSWORD, self::PASSWORD]);

        $status = $this->tester->execute(['email' => 'Ana@Example.com']);

        self::assertSame(0, $status);
        $user = $this->users->ofEmail('ana@example.com') ?? self::fail('El usuario no se creó.');
        self::assertSame('hashed:'.self::PASSWORD, $user->passwordHash());
        self::assertSame([], $this->memberships->forUser($user->id()));
    }

    #[Test]
    public function neverPrintsThePassword(): void
    {
        $this->tester->setInputs([self::PASSWORD, self::PASSWORD]);

        $this->tester->execute(['email' => 'ana@example.com']);

        self::assertStringNotContainsString(self::PASSWORD, $this->tester->getDisplay());
    }

    #[Test]
    public function createsTheOrganizationWithTheUserAsAdministratorDerivingTheSlugFromTheName(): void
    {
        $this->tester->setInputs([self::PASSWORD, self::PASSWORD]);

        $status = $this->tester->execute(['email' => 'ana@example.com', '--organization' => 'Mi organización']);

        self::assertSame(0, $status);
        $organization = $this->organizations->ofSlug('mi-organizacion') ?? self::fail('La organización no se creó.');
        self::assertSame('Mi organización', $organization->name());

        // Una transacción para el usuario y la organización, y otra anidada dentro para la organización.
        self::assertSame(2, $this->transactions->transactions);

        $user = $this->users->ofEmail('ana@example.com') ?? self::fail('El usuario no se creó.');
        $memberships = $this->memberships->forUser($user->id());
        self::assertCount(1, $memberships);
        self::assertSame(Role::Admin, $memberships[0]->role());
        self::assertTrue($memberships[0]->organizationId()->equals($organization->id()));
    }

    #[Test]
    public function usesTheExplicitSlugWhenGiven(): void
    {
        $this->tester->setInputs([self::PASSWORD, self::PASSWORD]);

        $status = $this->tester->execute(['email' => 'ana@example.com', '--organization' => 'Mi organización', '--slug' => 'acme']);

        self::assertSame(0, $status);
        self::assertNotNull($this->organizations->ofSlug('acme'));
        self::assertNull($this->organizations->ofSlug('mi-organizacion'));
    }

    #[Test]
    public function failsWhenThePasswordsDoNotMatchAndCreatesNothing(): void
    {
        $this->tester->setInputs([self::PASSWORD, 'otra contraseña distinta']);

        $status = $this->tester->execute(['email' => 'ana@example.com']);

        self::assertSame(1, $status);
        self::assertStringContainsString('no coinciden', $this->tester->getDisplay());
        self::assertNull($this->users->ofEmail('ana@example.com'));
    }

    #[Test]
    public function failsWhenThePasswordIsTooShortAndCreatesNothing(): void
    {
        $this->tester->setInputs(['corta', 'corta']);

        $status = $this->tester->execute(['email' => 'ana@example.com']);

        self::assertSame(1, $status);
        self::assertStringContainsString('12', $this->tester->getDisplay());
        self::assertNull($this->users->ofEmail('ana@example.com'));
    }

    #[Test]
    public function failsWhenTheEmailIsAlreadyRegistered(): void
    {
        $this->tester->setInputs([self::PASSWORD, self::PASSWORD]);
        $this->tester->execute(['email' => 'ana@example.com']);

        $this->tester->setInputs([self::PASSWORD, self::PASSWORD]);
        $status = $this->tester->execute(['email' => 'ANA@example.com']);

        self::assertSame(1, $status);
        self::assertStringContainsString('ana@example.com', $this->tester->getDisplay());
    }

    #[Test]
    public function failsWithAnInvalidEmailAndCreatesNothing(): void
    {
        $this->tester->setInputs([self::PASSWORD, self::PASSWORD]);

        $status = $this->tester->execute(['email' => 'no-es-un-email']);

        self::assertSame(1, $status);
        self::assertStringContainsString('email', $this->tester->getDisplay());
    }

    #[Test]
    public function doesNotCreateTheUserWhenTheOrganizationSlugIsInvalid(): void
    {
        $this->tester->setInputs([self::PASSWORD, self::PASSWORD]);

        $status = $this->tester->execute(['email' => 'ana@example.com', '--organization' => 'Mi organización', '--slug' => 'No Válido']);

        self::assertSame(1, $status);
        self::assertStringContainsString('slug', $this->tester->getDisplay());
        self::assertNull($this->users->ofEmail('ana@example.com'));
    }

    #[Test]
    public function doesNotCreateTheUserWhenTheOrganizationSlugIsAlreadyTaken(): void
    {
        $this->tester->setInputs([self::PASSWORD, self::PASSWORD]);
        $this->tester->execute(['email' => 'ana@example.com', '--organization' => 'Acme']);

        $this->tester->setInputs([self::PASSWORD, self::PASSWORD]);
        $status = $this->tester->execute(['email' => 'luis@example.com', '--organization' => 'Acme']);

        self::assertSame(1, $status);
        self::assertStringContainsString('acme', $this->tester->getDisplay());
        self::assertNull($this->users->ofEmail('luis@example.com'));
    }

    #[Test]
    public function failsInNonInteractiveModeBecauseItCannotAskForThePassword(): void
    {
        $status = $this->tester->execute(['email' => 'ana@example.com'], ['interactive' => false]);

        self::assertSame(1, $status);
        self::assertNull($this->users->ofEmail('ana@example.com'));
    }
}
