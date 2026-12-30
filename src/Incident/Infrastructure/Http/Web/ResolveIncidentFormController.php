<?php

declare(strict_types=1);

namespace App\Incident\Infrastructure\Http\Web;

use App\Identity\Infrastructure\Security\CurrentActor;
use App\Incident\Application\ResolveIncidentCommand;
use App\Incident\Application\ResolveIncidentHandler;
use App\Shared\Infrastructure\Http\CsrfGuard;
use App\Shared\Infrastructure\Http\UuidRequirement;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[Route(
    '/app/organizations/{organizationId}/incidents/{incidentId}/resolve',
    name: 'web_incident_resolve',
    requirements: ['organizationId' => UuidRequirement::PATTERN, 'incidentId' => UuidRequirement::PATTERN],
    methods: ['POST'],
)]
final readonly class ResolveIncidentFormController
{
    public function __construct(
        private CsrfGuard $csrf,
        private CurrentActor $actor,
        private ResolveIncidentHandler $resolve,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Request $request, string $organizationId, string $incidentId): Response
    {
        $this->csrf->assertValid($request, 'incident_resolve');

        ($this->resolve)(new ResolveIncidentCommand(
            $this->actor->id()->value,
            $organizationId,
            $incidentId,
            $request->request->getString('resolution'),
        ));

        return new RedirectResponse(
            $this->urls->generate('web_incident_detail', ['organizationId' => $organizationId, 'incidentId' => $incidentId]),
            Response::HTTP_SEE_OTHER,
        );
    }
}
