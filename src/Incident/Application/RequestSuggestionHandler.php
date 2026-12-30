<?php

declare(strict_types=1);

namespace App\Incident\Application;

use App\Identity\Domain\UserId;
use App\Incident\Domain\IncidentId;
use App\Incident\Domain\IncidentNotFound;
use App\Incident\Domain\IncidentRepository;
use App\Incident\Domain\SolutionSuggestion;
use App\Incident\Domain\SolutionSuggestions;
use App\Incident\Domain\SuggestionNotQueued;
use App\Incident\Domain\SuggestionQueue;
use App\Organization\Application\OrganizationAccess;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;
use App\Shared\Domain\Clock;

/**
 * Caso de uso (command): pide una solución sugerida. Requiere el permiso ManageIncidents.
 *
 * Solo autoriza y encola. El estado `pending` se guarda ANTES de encolar.
 */
final readonly class RequestSuggestionHandler
{
    public function __construct(
        private OrganizationAccess $access,
        private IncidentRepository $incidents,
        private SolutionSuggestions $suggestions,
        private SuggestionQueue $queue,
        private Clock $clock,
    ) {
    }

    /**
     * @throws IncidentNotFound si la incidencia no existe en la organización
     */
    public function __invoke(RequestSuggestionCommand $command): void
    {
        $organizationId = OrganizationId::fromString($command->organizationId);
        $incidentId = IncidentId::fromString($command->incidentId);

        $this->access->assertCan($organizationId, UserId::fromString($command->actorId), Permission::ManageIncidents);

        if (null === $this->incidents->ofId($organizationId, $incidentId)) {
            throw IncidentNotFound::create();
        }

        $previous = $this->suggestions->ofIncident($organizationId, $incidentId);
        $now = $this->clock->now();
        if (true === $previous?->isInProgress($now)) {
            return;
        }

        $pending = SolutionSuggestion::pending($organizationId, $incidentId, $now, $previous);
        $this->suggestions->save($pending);

        try {
            $this->queue->enqueue($organizationId, $incidentId);
        } catch (SuggestionNotQueued $failure) {
            $this->suggestions->save($pending->failed($failure->getMessage(), $this->clock->now()));
        }
    }
}
