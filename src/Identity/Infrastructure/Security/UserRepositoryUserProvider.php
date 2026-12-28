<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use App\Identity\Domain\User;
use App\Identity\Domain\UserRepository;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * @implements UserProviderInterface<SecurityUser>
 */
final readonly class UserRepositoryUserProvider implements UserProviderInterface
{
    public function __construct(private UserRepository $users)
    {
    }

    public function loadUserByIdentifier(string $identifier): SecurityUser
    {
        try {
            $email = User::normalizeEmail($identifier);
        } catch (\InvalidArgumentException $exception) {
            // Lo que llega del formulario es input del atacante: nunca debe acabar en un error 500.
            throw new UserNotFoundException(previous: $exception);
        }

        $user = $this->users->ofEmail($email) ?? throw new UserNotFoundException();

        return SecurityUser::fromDomain($user);
    }

    public function refreshUser(UserInterface $user): SecurityUser
    {
        if (!$user instanceof SecurityUser) {
            throw new UnsupportedUserException(\sprintf('Clase de usuario no soportada: %s.', $user::class));
        }

        $current = $this->users->ofId($user->id()) ?? throw new UserNotFoundException();

        return SecurityUser::fromDomain($current);
    }

    public function supportsClass(string $class): bool
    {
        return SecurityUser::class === $class || is_subclass_of($class, SecurityUser::class);
    }
}
