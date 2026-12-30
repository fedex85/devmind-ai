<?php

declare(strict_types=1);

namespace App\Incident\Application;

use App\Identity\Domain\UserId;
use App\Incident\Domain\IncidentRepository;
use App\Incident\Domain\IncidentStatus;
use App\Organization\Application\OrganizationAccess;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;
use App\Project\Domain\ProjectRepository;

/**
 * Caso de uso (query): incidencias de la organización, las abiertas primero. Requiere el permiso ViewProjects.
 */
final readonly class ListIncidentsHandler
{
    public const LIMIT = 100;

    public function __construct(
        private OrganizationAccess $access,
        private ProjectRepository $projects,
        private IncidentRepository $incidents,
    ) {
    }

    public function __invoke(ListIncidentsQuery $query): IncidentListView
    {
        $organizationId = OrganizationId::fromString($query->organizationId);
        $this->access->assertCan($organizationId, UserId::fromString($query->actorId), Permission::ViewProjects);

        $projects = [];
        foreach ($this->projects->ofOrganization($organizationId) as $project) {
            $projects[$project->id()->value] = $project;
        }

        $status = IncidentStatus::tryFrom($query->status ?? '');
        $projectId = ($projects[$query->projectId ?? ''] ?? null)?->id();

        // Se pide una de más para saber si la lista queda cortada.
        $incidents = $this->incidents->ofOrganization($organizationId, $status, $projectId, self::LIMIT + 1);

        return new IncidentListView(
            \array_slice($incidents, 0, self::LIMIT),
            \count($incidents) > self::LIMIT,
            $projects,
            $status,
            $projectId,
        );
    }
}
