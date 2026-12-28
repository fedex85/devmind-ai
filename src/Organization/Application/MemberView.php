<?php

declare(strict_types=1);

namespace App\Organization\Application;

use App\Identity\Domain\UserId;
use App\Organization\Domain\Role;

/**
 * Lectura (CQRS) de un miembro: une la pertenencia con los datos visibles del usuario.
 */
final readonly class MemberView
{
    public function __construct(
        public UserId $userId,
        public string $email,
        public Role $role,
        public \DateTimeImmutable $joinedAt,
    ) {
    }
}
