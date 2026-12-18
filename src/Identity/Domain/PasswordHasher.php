<?php

declare(strict_types=1);

namespace App\Identity\Domain;

/**
 * Puerto de salida: el dominio no conoce el algoritmo de hash concreto.
 */
interface PasswordHasher
{
    public function hash(string $plainPassword): string;

    public function verify(string $hashedPassword, string $plainPassword): bool;
}
