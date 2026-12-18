<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Identity\Domain\PasswordHasher;

final readonly class FakePasswordHasher implements PasswordHasher
{
    public function hash(string $plainPassword): string
    {
        return 'hashed:'.$plainPassword;
    }

    public function verify(string $hashedPassword, string $plainPassword): bool
    {
        return $this->hash($plainPassword) === $hashedPassword;
    }
}
