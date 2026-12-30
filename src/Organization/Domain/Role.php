<?php

declare(strict_types=1);

namespace App\Organization\Domain;

/**
 * Rol de un miembro dentro de UNA organización. La matriz rol -> permisos vive aquí, en el dominio,
 * y es la única fuente de verdad de la autorización (ver ADR 0004).
 */
enum Role: string
{
    case Admin = 'admin';
    case Developer = 'developer';
    case Viewer = 'viewer';

    /**
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => Permission::cases(),
            self::Developer => [Permission::ViewProjects, Permission::RegisterProject, Permission::SyncRepositories, Permission::RunAnalysis, Permission::ManageIncidents],
            self::Viewer => [Permission::ViewProjects],
        };
    }

    public function can(Permission $permission): bool
    {
        return \in_array($permission, $this->permissions(), true);
    }
}
