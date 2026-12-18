<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Http;

use App\Identity\Infrastructure\Security\CurrentActor;
use App\Organization\Application\CreateOrganizationCommand;
use App\Organization\Application\CreateOrganizationHandler;
use App\Shared\Infrastructure\Http\JsonRequestBody;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/organizations', name: 'api_organizations_create', defaults: ['_api' => true, '_format' => 'json'], methods: ['POST'])]
final readonly class CreateOrganizationController
{
    public function __construct(
        private CreateOrganizationHandler $handler,
        private CurrentActor $actor,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $body = JsonRequestBody::decode($request);

        $id = ($this->handler)(new CreateOrganizationCommand(
            $this->actor->id()->value,
            JsonRequestBody::string($body, 'name'),
            JsonRequestBody::string($body, 'slug'),
        ));

        return new JsonResponse(['id' => $id->value], Response::HTTP_CREATED);
    }
}
