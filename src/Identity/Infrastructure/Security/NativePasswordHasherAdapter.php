<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use App\Identity\Domain\PasswordHasher;
use Symfony\Component\PasswordHasher\Hasher\NativePasswordHasher;

/**
 * Adaptador sobre el hasher nativo de Symfony (algoritmo "auto": bcrypt/argon2 según el runtime, con sal).
 */
final readonly class NativePasswordHasherAdapter implements PasswordHasher
{
    private NativePasswordHasher $hasher;

    public function __construct()
    {
        $this->hasher = new NativePasswordHasher();
    }

    public function hash(#[\SensitiveParameter] string $plainPassword): string
    {
        return $this->hasher->hash($plainPassword);
    }

    public function verify(string $hashedPassword, #[\SensitiveParameter] string $plainPassword): bool
    {
        return $this->hasher->verify($hashedPassword, $plainPassword);
    }
}
