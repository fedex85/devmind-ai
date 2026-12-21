<?php

declare(strict_types=1);

namespace App\Git\Infrastructure\Http\Web;

use App\Git\Application\GetRepositoryOverviewHandler;
use App\Git\Application\GetRepositoryOverviewQuery;
use App\Git\Application\RequestRepositorySyncCommand;
use App\Git\Application\RequestRepositorySyncHandler;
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
    '/app/organizations/{organizationId}/projects/{projectId}/sync',
    name: 'web_project_sync',
    requirements: ['organizationId' => UuidRequirement::PATTERN, 'projectId' => UuidRequirement::PATTERN],
    methods: ['POST'],
)]
final readonly class SyncRepositoryFormController
{
    public function __construct(
        private CsrfGuard $csrf,
        private CurrentActor $actor,
        private RequestRepositorySyncHandler $requestSync,
        private GetRepositoryOverviewHandler $overview,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Request $request, string $organizationId, string $projectId): Response
    {
        $this->csrf->assertValid($request, 'repository_sync');

        $actorId = $this->actor->id()->value;

        try {
            ($this->requestSync)(new RequestRepositorySyncCommand($actorId, $organizationId, $projectId));
        } catch (UnsupportedRepository $error) {
            // 422: Turbo solo pinta la respuesta de un formulario si es un error o una redirección.
            return new Response($this->twig->render('project/detail.html.twig', [
                'organizationId' => OrganizationId::fromString($organizationId),
                'overview' => ($this->overview)(new GetRepositoryOverviewQuery($actorId, $organizationId, $projectId)),
                'error' => $error->getMessage(),
            ]), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new RedirectResponse(
            $this->urls->generate('web_project_detail', ['organizationId' => $organizationId, 'projectId' => $projectId]),
            Response::HTTP_SEE_OTHER,
        );
    }
}
