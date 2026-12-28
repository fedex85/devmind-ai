<?php

declare(strict_types=1);

namespace App\Project\Infrastructure\Http\Web;

use App\Identity\Infrastructure\Security\CurrentActor;
use App\Organization\Domain\OrganizationId;
use App\Project\Application\ListProjectsHandler;
use App\Project\Application\ListProjectsQuery;
use App\Project\Application\RegisterProjectCommand;
use App\Project\Application\RegisterProjectHandler;
use App\Project\Domain\ProjectAlreadyRegistered;
use App\Shared\Infrastructure\Http\CsrfGuard;
use App\Shared\Infrastructure\Http\UuidRequirement;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

#[Route(
    '/app/organizations/{organizationId}/projects',
    name: 'web_projects_register',
    requirements: ['organizationId' => UuidRequirement::PATTERN],
    methods: ['POST'],
)]
final readonly class RegisterProjectFormController
{
    public function __construct(
        private CsrfGuard $csrf,
        private CurrentActor $actor,
        private RegisterProjectHandler $register,
        private ListProjectsHandler $projects,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Request $request, string $organizationId): Response
    {
        $this->csrf->assertValid($request, 'project_register');

        $name = $this->field($request, 'name');
        $repositoryUrl = $this->field($request, 'repositoryUrl');
        $actorId = $this->actor->id()->value;

        try {
            ($this->register)(new RegisterProjectCommand($actorId, $organizationId, $name, $repositoryUrl));
        } catch (ProjectAlreadyRegistered|\InvalidArgumentException $error) {
            // 422: Turbo solo pinta la respuesta de un formulario si es un error o una redirección.
            return new Response($this->twig->render('project/index.html.twig', [
                'organizationId' => OrganizationId::fromString($organizationId),
                'projects' => ($this->projects)(new ListProjectsQuery($actorId, $organizationId)),
                'error' => $error->getMessage(),
                'name' => $name,
                'repositoryUrl' => $repositoryUrl,
            ]), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new RedirectResponse(
            $this->urls->generate('web_projects_index', ['organizationId' => $organizationId]),
            Response::HTTP_SEE_OTHER,
        );
    }

    private function field(Request $request, string $key): string
    {
        $value = $request->request->get($key);

        return \is_string($value) ? $value : '';
    }
}
