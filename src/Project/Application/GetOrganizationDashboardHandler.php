<?php

declare(strict_types=1);

namespace App\Project\Application;

use App\Identity\Domain\UserId;
use App\Organization\Application\OrganizationAccess;
use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\MembershipRepository;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\OrganizationRepository;
use App\Organization\Domain\Permission;
use App\Organization\Domain\Role;
use App\Project\Domain\ProjectEventLog;
use App\Project\Domain\ProjectRepository;

/**
 * Caso de uso (query): resumen de una organización para su dashboard. Requiere el permiso ViewProjects.
 *
 * Vive en el módulo Project porque este ya depende de Organization (autorización) y el resumen
 * necesita sus proyectos y su histórico; así se evita una dependencia circular entre módulos.
 */
final readonly class GetOrganizationDashboardHandler
{
    private const RECENT_ACTIVITY = 10;

    public function __construct(
        private OrganizationAccess $access,
        private OrganizationRepository $organizations,
        private MembershipRepository $memberships,
        private ProjectRepository $projects,
        private ProjectEventLog $events,
    ) {
    }

    public function __invoke(GetOrganizationDashboardQuery $query): OrganizationDashboard
    {
        $organizationId = OrganizationId::fromString($query->organizationId);
        $actorId = UserId::fromString($query->actorId);

        // Primero la autorización: una organización ajena y una inexistente son indistinguibles.
        $this->access->assertCan($organizationId, $actorId, Permission::ViewProjects);

        $organization = $this->organizations->ofId($organizationId);
        $actorMembership = $this->memberships->ofUser($organizationId, $actorId);
        if (null === $organization || null === $actorMembership) {
            // Pertenencia huérfana (sin claves foráneas entre agregados): se trata como acceso denegado.
            throw AccessDenied::create();
        }

        $membersByRole = [];
        foreach (Role::cases() as $role) {
            $membersByRole[$role->value] = 0;
        }
        foreach ($this->memberships->ofOrganization($organizationId) as $membership) {
            ++$membersByRole[$membership->role()->value];
        }

        return new OrganizationDashboard(
            $organizationId,
            $organization->name(),
            $actorMembership->role(),
            \count($this->projects->ofOrganization($organizationId)),
            $membersByRole,
            $this->events->recentForOrganization($organizationId, self::RECENT_ACTIVITY),
        );
    }
}
