<?php

declare(strict_types=1);

namespace App\Incident\Application;

use App\Identity\Domain\UserId;
use App\Incident\Domain\ErrorOccurrences;
use App\Incident\Domain\Fingerprint;
use App\Incident\Domain\IncidentId;
use App\Incident\Domain\IncidentNotFound;
use App\Incident\Domain\IncidentRepository;
use App\Incident\Domain\SolutionSuggestions;
use App\Organization\Application\OrganizationAccess;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;
use App\Project\Domain\ProjectRepository;
use App\Shared\Domain\Clock;

/**
 * Caso de uso (query): una incidencia con sus últimas apariciones y su sugerencia. Requiere el permiso ViewProjects.
 */
final readonly class GetIncidentHandler
{
    private const LATEST = 10;

    public function __construct(
        private OrganizationAccess $access,
        private ProjectRepository $projects,
        private IncidentRepository $incidents,
        private ErrorOccurrences $occurrences,
        private SolutionSuggestions $suggestions,
        private Clock $clock,
    ) {
    }

    /**
     * @throws IncidentNotFound si la incidencia no existe en la organización
     */
    public function __invoke(GetIncidentQuery $query): IncidentDetailView
    {
        $organizationId = OrganizationId::fromString($query->organizationId);
        $this->access->assertCan($organizationId, UserId::fromString($query->actorId), Permission::ViewProjects);

        $incident = $this->incidents->ofId($organizationId, IncidentId::fromString($query->incidentId)) ?? throw IncidentNotFound::create();

        $suggestion = $this->suggestions->ofIncident($organizationId, $incident->id());

        $similar = [];
        foreach ($suggestion->similarIncidents ?? [] as $id) {
            $found = $this->incidents->ofId($organizationId, $id);
            if (null !== $found) {
                $similar[] = $found;
            }
        }

        return new IncidentDetailView(
            $incident,
            $this->projects->ofId($organizationId, $incident->projectId()),
            $this->occurrences->latest($organizationId, $incident->projectId(), Fingerprint::fromHash($incident->fingerprint()), self::LATEST),
            $suggestion,
            $suggestion?->isInProgress($this->clock->now()) ?? false,
            $similar,
        );
    }
}
