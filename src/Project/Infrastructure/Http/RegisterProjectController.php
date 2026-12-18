<?php

declare(strict_types=1);

namespace App\Project\Infrastructure\Http;

use App\Identity\Infrastructure\Security\CurrentActor;
use App\Project\Application\RegisterProjectCommand;
use App\Project\Application\RegisterProjectHandler;
use App\Shared\Infrastructure\Http\JsonRequestBody;
use App\Shared\Infrastructure\Http\UuidRequirement;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(
    '/organizations/{organizationId}/projects',
    name: 'api_projects_register',
    requirements: ['organizationId' => UuidRequirement::PATTERN],
    defaults: ['_api' => true, '_format' => 'json'],
    methods: ['POST'],
)]
final readonly class RegisterProjectController
{
    public function __construct(
        private RegisterProjectHandler $handler,
        private CurrentActor $actor,
    ) {
    }

    public function __invoke(Request $request, string $organizationId): JsonResponse
    {
        $body = JsonRequestBody::decode($request);

        $id = ($this->handler)(new RegisterProjectCommand(
            $this->actor->id()->value,
            $organizationId,
            JsonRequestBody::string($body, 'name'),
            JsonRequestBody::string($body, 'repositoryUrl'),
        ));

        return new JsonResponse(['id' => $id->value], Response::HTTP_CREATED);
    }
}
