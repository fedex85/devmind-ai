<?php

declare(strict_types=1);

namespace App\Identity\Application;

use App\Identity\Domain\PasswordHasher;
use App\Identity\Domain\PasswordPolicy;
use App\Identity\Domain\User;
use App\Identity\Domain\UserAlreadyRegistered;
use App\Identity\Domain\UserId;
use App\Identity\Domain\UserRepository;
use App\Shared\Domain\Clock;

final readonly class RegisterUserHandler
{
    public function __construct(
        private UserRepository $users,
        private PasswordHasher $hasher,
        private Clock $clock,
    ) {
    }

    public function __invoke(RegisterUserCommand $command): UserId
    {
        $email = User::normalizeEmail($command->email);
        PasswordPolicy::assertAcceptable($command->plainPassword);

        if (null !== $this->users->ofEmail($email)) {
            throw UserAlreadyRegistered::withEmail($email);
        }

        $user = User::register(UserId::generate(), $email, $this->hasher->hash($command->plainPassword), $this->clock->now());
        $this->users->save($user);

        return $user->id();
    }
}
