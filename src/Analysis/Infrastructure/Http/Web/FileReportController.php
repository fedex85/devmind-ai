<?php

declare(strict_types=1);

namespace App\Analysis\Infrastructure\Http\Web;

use App\Analysis\Application\GetFileReportHandler;
use App\Analysis\Application\GetFileReportQuery;
use App\Identity\Infrastructure\Security\CurrentActor;
use App\Organization\Domain\OrganizationId;
use App\Shared\Infrastructure\Http\UuidRequirement;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

#[Route(
    '/app/organizations/{organizationId}/projects/{projectId}/quality/report',
    name: 'web_project_quality_report',
    requirements: ['organizationId' => UuidRequirement::PATTERN, 'projectId' => UuidRequirement::PATTERN],
    methods: ['GET'],
)]
final readonly class FileReportController
{
    public function __construct(
        private GetFileReportHandler $report,
        private CurrentActor $actor,
        private Environment $twig,
    ) {
    }

    public function __invoke(Request $request, string $organizationId, string $projectId): Response
    {
        $path = $request->query->getString('path');

        return new Response($this->twig->render('quality/report.html.twig', [
            'view' => ($this->report)(new GetFileReportQuery($this->actor->id()->value, $organizationId, $projectId, $path)),
            'organizationId' => OrganizationId::fromString($organizationId),
        ]));
    }
}
