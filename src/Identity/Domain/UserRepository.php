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

    /**
     * Busca de una vez los usuarios pedidos; los que no existen se omiten.
     *
     * @param list<UserId> $ids
     *
     * @return array<string, User> indexado por el valor del identificador
     */
    public function ofIds(array $ids): array;

    /** Busca por email ya normalizado (minúsculas). */
    public function ofEmail(string $email): ?User;
}
