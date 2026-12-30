<?php

declare(strict_types=1);

namespace App\Incident\Infrastructure\Http\Web;

use App\Identity\Infrastructure\Security\CurrentActor;
use App\Incident\Application\RevokeIngestKeyCommand;
use App\Incident\Application\RevokeIngestKeyHandler;
use App\Shared\Infrastructure\Http\CsrfGuard;
use App\Shared\Infrastructure\Http\UuidRequirement;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[Route(
    '/app/organizations/{organizationId}/projects/{projectId}/ingest-key/revoke',
    name: 'web_ingest_key_revoke',
    requirements: ['organizationId' => UuidRequirement::PATTERN, 'projectId' => UuidRequirement::PATTERN],
    methods: ['POST'],
)]
final readonly class RevokeIngestKeyFormController
{
    public function __construct(
        private CsrfGuard $csrf,
        private CurrentActor $actor,
        private RevokeIngestKeyHandler $revoke,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Request $request, string $organizationId, string $projectId): Response
    {
        $this->csrf->assertValid($request, 'ingest_key');

        ($this->revoke)(new RevokeIngestKeyCommand($this->actor->id()->value, $organizationId, $projectId));

        return new RedirectResponse(
            $this->urls->generate('web_ingest_key', ['organizationId' => $organizationId, 'projectId' => $projectId]),
            Response::HTTP_SEE_OTHER,
        );
    }
}
