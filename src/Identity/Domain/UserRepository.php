<?php

declare(strict_types=1);

namespace App\Identity\Domain;

/**
 * Puerto de salida de persistencia de usuarios. Los usuarios son globales (sin tenant).
 */
interface UserRepository
{
    public function save(User $user): void;

    public function ofId(UserId $id): ?User;

    /** Busca por email ya normalizado (minúsculas). */
    public function ofEmail(string $email): ?User;
}
