<?php

declare(strict_types=1);

namespace App\Incident\Infrastructure\Http\Web;

use App\Identity\Infrastructure\Security\CurrentActor;
use App\Incident\Application\GetIngestKeyHandler;
use App\Incident\Application\GetIngestKeyQuery;
use App\Incident\Application\IssueIngestKeyCommand;
use App\Incident\Application\IssueIngestKeyHandler;
use App\Organization\Domain\OrganizationId;
use App\Shared\Infrastructure\Http\CsrfGuard;
use App\Shared\Infrastructure\Http\UuidRequirement;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * Genera la clave y la muestra en la misma respuesta, sin redirigir: llevarla a otra página obligaría a
 * dejarla escrita en la sesión. Por eso el formulario no usa Turbo y la respuesta no se guarda en caché.
 */
#[Route(
    '/app/organizations/{organizationId}/projects/{projectId}/ingest-key',
    name: 'web_ingest_key_issue',
    requirements: ['organizationId' => UuidRequirement::PATTERN, 'projectId' => UuidRequirement::PATTERN],
    methods: ['POST'],
)]
final readonly class IssueIngestKeyFormController
{
    public function __construct(
        private CsrfGuard $csrf,
        private CurrentActor $actor,
        private IssueIngestKeyHandler $issue,
        private GetIngestKeyHandler $ingestKey,
        private Environment $twig,
    ) {
    }

    public function __invoke(Request $request, string $organizationId, string $projectId): Response
    {
        $this->csrf->assertValid($request, 'ingest_key');

        $actorId = $this->actor->id()->value;
        $secret = ($this->issue)(new IssueIngestKeyCommand($actorId, $organizationId, $projectId));

        return new Response(
            $this->twig->render('incident/ingest_key.html.twig', [
                'view' => ($this->ingestKey)(new GetIngestKeyQuery($actorId, $organizationId, $projectId)),
                'organizationId' => OrganizationId::fromString($organizationId),
                'secret' => $secret,
            ]),
            Response::HTTP_OK,
            ['Cache-Control' => 'no-store'],
        );
    }
}
