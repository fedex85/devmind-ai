<?php

declare(strict_types=1);

namespace App\Git\Application;

use App\Git\Domain\RepositorySnapshots;
use App\Identity\Domain\UserId;
use App\Organization\Application\OrganizationAccess;
use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\MembershipRepository;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;
use App\Project\Domain\ProjectId;
use App\Project\Domain\ProjectNotFound;
use App\Project\Domain\ProjectRepository;
use App\Shared\Domain\Clock;

/**
 * Caso de uso (query): proyecto y foto de su repositorio. Requiere el permiso ViewProjects.
 */
final readonly class GetRepositoryOverviewHandler
{
    public function __construct(
        private OrganizationAccess $access,
        private MembershipRepository $memberships,
        private ProjectRepository $projects,
        private RepositorySnapshots $snapshots,
        private Clock $clock,
    ) {
    }

    /**
     * @throws ProjectNotFound si el proyecto no existe en la organización
     */
    public function __invoke(GetRepositoryOverviewQuery $query): RepositoryOverview
    {
        $organizationId = OrganizationId::fromString($query->organizationId);
        $actorId = UserId::fromString($query->actorId);
        $projectId = ProjectId::fromString($query->projectId);

        // Primero la autorización: una organización ajena y una inexistente son indistinguibles.
        $this->access->assertCan($organizationId, $actorId, Permission::ViewProjects);

        $membership = $this->memberships->ofUser($organizationId, $actorId);
        if (null === $membership) {
            // Pertenencia huérfana: se trata como acceso denegado (mismo criterio que el dashboard).
            throw AccessDenied::create();
        }

        $project = $this->projects->ofId($organizationId, $projectId) ?? throw ProjectNotFound::create();

        $snapshot = $this->snapshots->ofProject($organizationId, $projectId);

        return new RepositoryOverview(
            $project,
            $snapshot,
            $membership->role()->can(Permission::SyncRepositories),
            $snapshot?->isSyncInProgress($this->clock->now()) ?? false,
        );
    }
}
