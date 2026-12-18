<?php

declare(strict_types=1);

namespace App\Project\Infrastructure\Http\Web;

use App\Identity\Infrastructure\Security\CurrentActor;
use App\Project\Application\GetOrganizationDashboardHandler;
use App\Project\Application\GetOrganizationDashboardQuery;
use App\Shared\Infrastructure\Http\UuidRequirement;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

#[Route(
    '/app/organizations/{organizationId}',
    name: 'web_organization_dashboard',
    requirements: ['organizationId' => UuidRequirement::PATTERN],
    methods: ['GET'],
)]
final readonly class OrganizationDashboardController
{
    public function __construct(
        private GetOrganizationDashboardHandler $handler,
        private CurrentActor $actor,
        private Environment $twig,
    ) {
    }

    public function __invoke(string $organizationId): Response
    {
        $dashboard = ($this->handler)(new GetOrganizationDashboardQuery($this->actor->id()->value, $organizationId));

        return new Response($this->twig->render('organization/dashboard.html.twig', ['dashboard' => $dashboard]));
    }
}
