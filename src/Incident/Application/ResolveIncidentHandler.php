<?php

declare(strict_types=1);

namespace App\Incident\Application;

use App\Identity\Domain\UserId;
use App\Incident\Domain\IncidentId;
use App\Incident\Domain\IncidentNotFound;
use App\Incident\Domain\IncidentRepository;
use App\Organization\Application\OrganizationAccess;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;
use App\Shared\Domain\Clock;

/**
 * Caso de uso (command): marca una incidencia como resuelta. Requiere el permiso ManageIncidents.
 */
final readonly class ResolveIncidentHandler
{
    public function __construct(
        private OrganizationAccess $access,
        private IncidentRepository $incidents,
        private Clock $clock,
    ) {
    }

    /**
     * @throws IncidentNotFound si la incidencia no existe en la organización
     */
    public function __invoke(ResolveIncidentCommand $command): void
    {
        $organizationId = OrganizationId::fromString($command->organizationId);
        $this->access->assertCan($organizationId, UserId::fromString($command->actorId), Permission::ManageIncidents);

        $incident = $this->incidents->ofId($organizationId, IncidentId::fromString($command->incidentId)) ?? throw IncidentNotFound::create();
        $incident->resolve($this->clock->now(), $command->resolution);

        $this->incidents->save($incident);
    }
}
