<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Identity\Domain\UserRepository;

final class InMemoryUserRepository implements UserRepository
{
    /** @var array<string, User> */
    private array $users = [];

    /** Cuántas veces se ha pedido uno solo: permite detectar consultas repetidas. */
    public int $singleLookups = 0;

    public function save(User $user): void
    {
        $this->users[$user->id()->value] = $user;
    }

    public function ofId(UserId $id): ?User
    {
        ++$this->singleLookups;

        return $this->users[$id->value] ?? null;
    }

    public function ofIds(array $ids): array
    {
        $found = [];
        foreach ($ids as $id) {
            if (isset($this->users[$id->value])) {
                $found[$id->value] = $this->users[$id->value];
            }
        }

        return $found;
    }

    public function ofEmail(string $email): ?User
    {
        foreach ($this->users as $user) {
            if ($user->email() === $email) {
                return $user;
            }
        }

        return null;
    }
}
