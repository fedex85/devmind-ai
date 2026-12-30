<?php

declare(strict_types=1);

namespace App\Incident\Application;

use App\Identity\Domain\UserId;
use App\Incident\Domain\IncidentRepository;
use App\Incident\Domain\Severity;
use App\Organization\Application\OrganizationAccess;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;

/**
 * Caso de uso (query): resumen de las incidencias abiertas de la organización. Requiere ViewProjects.
 */
final readonly class GetIncidentSummaryHandler
{
    private const MOST_REPEATED = 5;

    public function __construct(
        private OrganizationAccess $access,
        private IncidentRepository $incidents,
    ) {
    }

    public function __invoke(GetIncidentSummaryQuery $query): IncidentSummary
    {
        $organizationId = OrganizationId::fromString($query->organizationId);
        $this->access->assertCan($organizationId, UserId::fromString($query->actorId), Permission::ViewProjects);

        $bySeverity = $this->incidents->openBySeverity($organizationId);

        return new IncidentSummary(
            array_sum($bySeverity),
            $bySeverity[Severity::Critical->value] ?? 0,
            $this->incidents->mostRepeatedOpen($organizationId, self::MOST_REPEATED),
        );
    }
}
