<?php

declare(strict_types=1);

namespace App\Project\Infrastructure\Http\Web;

use App\Analysis\Application\GetQualitySummaryHandler;
use App\Analysis\Application\GetQualitySummaryQuery;
use App\Git\Application\GetRepositoryActivityHandler;
use App\Git\Application\GetRepositoryActivityQuery;
use App\Identity\Infrastructure\Security\CurrentActor;
use App\Incident\Application\GetIncidentSummaryHandler;
use App\Incident\Application\GetIncidentSummaryQuery;
use App\Project\Application\GetOrganizationDashboardHandler;
use App\Project\Application\GetOrganizationDashboardQuery;
use App\Project\Application\ListProjectsHandler;
use App\Project\Application\ListProjectsQuery;
use App\Shared\Infrastructure\Http\UuidRequirement;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * Compone el dashboard con cinco lecturas independientes. La composición vive aquí, en Infrastructure,
 * para que `Project` no dependa de `Git`, `Analysis` ni `Incident` (ADR 0008 y ADR 0009).
 */
#[Route(
    '/app/organizations/{organizationId}',
    name: 'web_organization_dashboard',
    requirements: ['organizationId' => UuidRequirement::PATTERN],
    methods: ['GET'],
)]
final readonly class OrganizationDashboardController
{
    public function __construct(
        private GetOrganizationDashboardHandler $dashboard,
        private ListProjectsHandler $projects,
        private GetRepositoryActivityHandler $repositoryActivity,
        private GetQualitySummaryHandler $quality,
        private GetIncidentSummaryHandler $incidents,
        private CurrentActor $actor,
        private Environment $twig,
    ) {
    }

    public function __invoke(string $organizationId): Response
    {
        $actorId = $this->actor->id()->value;

        // Primero el dashboard: aplica la autorización y fija el 403 igual para organización ajena e inexistente.
        $dashboard = ($this->dashboard)(new GetOrganizationDashboardQuery($actorId, $organizationId));

        return new Response($this->twig->render('organization/dashboard.html.twig', [
            'dashboard' => $dashboard,
            'projects' => ($this->projects)(new ListProjectsQuery($actorId, $organizationId)),
            'activity' => ($this->repositoryActivity)(new GetRepositoryActivityQuery($actorId, $organizationId)),
            'quality' => ($this->quality)(new GetQualitySummaryQuery($actorId, $organizationId)),
            'incidents' => ($this->incidents)(new GetIncidentSummaryQuery($actorId, $organizationId)),
        ]));
    }
}
