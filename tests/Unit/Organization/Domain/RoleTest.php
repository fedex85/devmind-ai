<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Domain;

use App\Organization\Domain\Permission;
use App\Organization\Domain\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RoleTest extends TestCase
{
    /**
     * @return iterable<string, array{Role, Permission, bool}>
     */
    public static function matrix(): iterable
    {
        yield 'admin ve proyectos' => [Role::Admin, Permission::ViewProjects, true];
        yield 'admin registra proyectos' => [Role::Admin, Permission::RegisterProject, true];
        yield 'admin gestiona miembros' => [Role::Admin, Permission::ManageMembers, true];
        yield 'admin sincroniza repositorios' => [Role::Admin, Permission::SyncRepositories, true];

        yield 'admin lanza analisis' => [Role::Admin, Permission::RunAnalysis, true];
        yield 'admin gestiona incidencias' => [Role::Admin, Permission::ManageIncidents, true];
        yield 'admin gestiona claves de envio' => [Role::Admin, Permission::ManageIngestKeys, true];

        yield 'desarrollador ve proyectos' => [Role::Developer, Permission::ViewProjects, true];
        yield 'desarrollador registra proyectos' => [Role::Developer, Permission::RegisterProject, true];
        yield 'desarrollador NO gestiona miembros' => [Role::Developer, Permission::ManageMembers, false];
        yield 'desarrollador sincroniza repositorios' => [Role::Developer, Permission::SyncRepositories, true];

        yield 'desarrollador lanza analisis' => [Role::Developer, Permission::RunAnalysis, true];
        yield 'desarrollador gestiona incidencias' => [Role::Developer, Permission::ManageIncidents, true];
        yield 'desarrollador NO gestiona claves de envio' => [Role::Developer, Permission::ManageIngestKeys, false];

        yield 'lector ve proyectos' => [Role::Viewer, Permission::ViewProjects, true];
        yield 'lector NO registra proyectos' => [Role::Viewer, Permission::RegisterProject, false];
        yield 'lector NO gestiona miembros' => [Role::Viewer, Permission::ManageMembers, false];
        yield 'lector NO sincroniza repositorios' => [Role::Viewer, Permission::SyncRepositories, false];
        yield 'lector NO lanza analisis' => [Role::Viewer, Permission::RunAnalysis, false];
        yield 'lector NO gestiona incidencias' => [Role::Viewer, Permission::ManageIncidents, false];
        yield 'lector NO gestiona claves de envio' => [Role::Viewer, Permission::ManageIngestKeys, false];
    }

    #[Test]
    #[DataProvider('matrix')]
    public function eachRoleHasExactlyItsPermissions(Role $role, Permission $permission, bool $expected): void
    {
        self::assertSame($expected, $role->can($permission));
    }

    #[Test]
    public function adminHoldsEveryPermissionThatExists(): void
    {
        foreach (Permission::cases() as $permission) {
            self::assertTrue(Role::Admin->can($permission), 'Admin debe tener '.$permission->value);
        }
    }
}
