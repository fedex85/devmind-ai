<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Http\Web;

use App\Identity\Infrastructure\Security\CurrentActor;
use App\Organization\Application\CreateOrganizationCommand;
use App\Organization\Application\CreateOrganizationHandler;
use App\Organization\Application\ListMyOrganizationsHandler;
use App\Organization\Application\ListMyOrganizationsQuery;
use App\Organization\Domain\OrganizationAlreadyExists;
use App\Shared\Infrastructure\Http\CsrfGuard;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

#[Route('/app/organizations', name: 'web_organization_create', methods: ['POST'])]
final readonly class CreateOrganizationFormController
{
    public function __construct(
        private CsrfGuard $csrf,
        private CurrentActor $actor,
        private CreateOrganizationHandler $handler,
        private ListMyOrganizationsHandler $organizations,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $this->csrf->assertValid($request, 'organization_create');

        $name = $this->field($request, 'name');
        $slug = $this->field($request, 'slug');
        $actorId = $this->actor->id();

        try {
            $organizationId = ($this->handler)(new CreateOrganizationCommand($actorId->value, $name, $slug));
        } catch (OrganizationAlreadyExists|\InvalidArgumentException $error) {
            // 422: Turbo solo pinta la respuesta de un formulario si es un error o una redirección.
            return new Response($this->twig->render('home.html.twig', [
                'organizations' => ($this->organizations)(new ListMyOrganizationsQuery($actorId->value)),
                'error' => $error->getMessage(),
                'name' => $name,
                'slug' => $slug,
            ]), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new RedirectResponse(
            $this->urls->generate('web_organization_dashboard', ['organizationId' => $organizationId->value]),
            Response::HTTP_SEE_OTHER,
        );
    }

    private function field(Request $request, string $key): string
    {
        $value = $request->request->get($key);

        return \is_string($value) ? $value : '';
    }
}
