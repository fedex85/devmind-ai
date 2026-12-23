<?php

declare(strict_types=1);

namespace App\Analysis\Infrastructure\Http\Web;

use App\Analysis\Application\GetProjectQualityHandler;
use App\Analysis\Application\GetProjectQualityQuery;
use App\Analysis\Application\RequestFileAnalysisCommand;
use App\Analysis\Application\RequestFileAnalysisHandler;
use App\Git\Domain\UnsupportedRepository;
use App\Identity\Infrastructure\Security\CurrentActor;
use App\Organization\Domain\OrganizationId;
use App\Shared\Infrastructure\Http\CsrfGuard;
use App\Shared\Infrastructure\Http\UuidRequirement;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

#[Route(
    '/app/organizations/{organizationId}/projects/{projectId}/quality/analyze',
    name: 'web_project_quality_analyze',
    requirements: ['organizationId' => UuidRequirement::PATTERN, 'projectId' => UuidRequirement::PATTERN],
    methods: ['POST'],
)]
final readonly class AnalyzeFileFormController
{
    public function __construct(
        private CsrfGuard $csrf,
        private CurrentActor $actor,
        private RequestFileAnalysisHandler $requestAnalysis,
        private GetProjectQualityHandler $quality,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Request $request, string $organizationId, string $projectId): Response
    {
        $this->csrf->assertValid($request, 'file_analysis');

        $actorId = $this->actor->id()->value;
        $path = $request->request->getString('path');

        try {
            ($this->requestAnalysis)(new RequestFileAnalysisCommand($actorId, $organizationId, $projectId, $path));
        } catch (UnsupportedRepository) {
            // La propia página explica el motivo. 422: Turbo solo pinta la respuesta de un formulario si es un error o una redirección.
            return new Response($this->twig->render('quality/index.html.twig', [
                'quality' => ($this->quality)(new GetProjectQualityQuery($actorId, $organizationId, $projectId)),
                'organizationId' => OrganizationId::fromString($organizationId),
            ]), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new RedirectResponse(
            $this->urls->generate('web_project_quality_report', ['organizationId' => $organizationId, 'projectId' => $projectId, 'path' => $path]),
            Response::HTTP_SEE_OTHER,
        );
    }
}
