<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\RegisterUserCommand;
use App\Identity\Application\RegisterUserHandler;
use App\Identity\Domain\UserAlreadyRegistered;
use App\Tests\Support\FakePasswordHasher;
use App\Tests\Support\FixedClock;
use App\Tests\Support\InMemoryUserRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RegisterUserHandlerTest extends TestCase
{
    private const PASSWORD = 'una contraseña larga y segura';

    private InMemoryUserRepository $users;
    private RegisterUserHandler $handler;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->handler = new RegisterUserHandler($this->users, new FakePasswordHasher(), new FixedClock());
    }

    #[Test]
    public function registersTheUserStoringOnlyTheHashOfThePassword(): void
    {
        $id = ($this->handler)(new RegisterUserCommand('Ana@Example.com', self::PASSWORD));

        $user = $this->users->ofId($id) ?? self::fail('El usuario no se guardó.');
        self::assertSame('ana@example.com', $user->email());
        self::assertSame('hashed:'.self::PASSWORD, $user->passwordHash());
        self::assertNotSame(self::PASSWORD, $user->passwordHash());
    }

    #[Test]
    public function rejectsADuplicatedEmailIgnoringCase(): void
    {
        ($this->handler)(new RegisterUserCommand('ana@example.com', self::PASSWORD));

        $this->expectException(UserAlreadyRegistered::class);

        ($this->handler)(new RegisterUserCommand('ANA@example.com', self::PASSWORD));
    }

    #[Test]
    public function rejectsAWeakPasswordAndSavesNothing(): void
    {
        try {
            ($this->handler)(new RegisterUserCommand('ana@example.com', 'corta'));
            self::fail('Debía rechazar la contraseña débil.');
        } catch (\InvalidArgumentException) {
            self::assertNull($this->users->ofEmail('ana@example.com'));
        }
    }
}
