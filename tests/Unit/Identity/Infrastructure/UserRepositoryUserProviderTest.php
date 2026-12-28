<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Infrastructure;

use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Identity\Infrastructure\Security\SecurityUser;
use App\Identity\Infrastructure\Security\UserRepositoryUserProvider;
use App\Tests\Support\InMemoryUserRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class UserRepositoryUserProviderTest extends TestCase
{
    private InMemoryUserRepository $users;
    private UserRepositoryUserProvider $provider;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->provider = new UserRepositoryUserProvider($this->users);
    }

    #[Test]
    public function loadsAUserByEmailIgnoringCaseAndSpaces(): void
    {
        $id = UserId::generate();
        $this->users->save(User::register($id, 'ana@example.com', 'hash', new \DateTimeImmutable()));

        $user = $this->provider->loadUserByIdentifier('  ANA@Example.com ');

        self::assertTrue($user->id()->equals($id));
    }

    #[Test]
    public function anUnknownEmailIsUserNotFound(): void
    {
        $this->expectException(UserNotFoundException::class);

        $this->provider->loadUserByIdentifier('nadie@example.com');
    }

    #[Test]
    public function aMalformedIdentifierIsUserNotFoundNotAnInvalidArgument(): void
    {
        // Lo que escribe el atacante en el formulario nunca debe provocar un error 500.
        $this->expectException(UserNotFoundException::class);

        $this->provider->loadUserByIdentifier('esto no es un email');
    }

    #[Test]
    public function refreshingReturnsTheCurrentDataOfTheUser(): void
    {
        $id = UserId::generate();
        $this->users->save(User::register($id, 'ana@example.com', 'hash-viejo', new \DateTimeImmutable()));
        $stale = $this->provider->loadUserByIdentifier('ana@example.com');

        $this->users->save(User::register($id, 'ana@example.com', 'hash-nuevo', new \DateTimeImmutable()));
        $fresh = $this->provider->refreshUser($stale);

        self::assertInstanceOf(SecurityUser::class, $fresh);
        self::assertSame('hash-nuevo', $fresh->getPassword());
    }

    #[Test]
    public function refreshingADeletedUserFails(): void
    {
        $stale = new SecurityUser(UserId::generate(), 'ana@example.com', 'hash');

        $this->expectException(UserNotFoundException::class);

        $this->provider->refreshUser($stale);
    }

    #[Test]
    public function refreshingAnotherKindOfUserIsUnsupported(): void
    {
        $this->expectException(UnsupportedUserException::class);

        $this->provider->refreshUser(new InMemoryUser('x', 'y'));
    }

    #[Test]
    public function onlySupportsItsOwnUserClass(): void
    {
        self::assertTrue($this->provider->supportsClass(SecurityUser::class));
        self::assertFalse($this->provider->supportsClass(InMemoryUser::class));
    }
}
