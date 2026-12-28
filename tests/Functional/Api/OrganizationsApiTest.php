<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Tests\Support\WebIntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class OrganizationsApiTest extends WebIntegrationTestCase
{
    #[Test]
    public function anAnonymousClientGetsAJson401NotARedirect(): void
    {
        $this->apiRequest('POST', '/organizations', ['name' => 'Acme', 'slug' => 'acme']);

        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('content-type', 'application/json');
    }

    #[Test]
    public function anAuthenticatedUserCreatesAnOrganizationAndBecomesItsAdmin(): void
    {
        $this->registerUser('ana@example.com');
        $this->logIn('ana@example.com');

        $this->apiRequest('POST', '/organizations', ['name' => 'Acme Corp', 'slug' => 'acme-corp']);

        self::assertResponseStatusCodeSame(201);
        $organizationId = $this->jsonResponse()['id'];
        self::assertIsString($organizationId);

        // Como administrador, puede registrar un proyecto en ella.
        $this->apiRequest('POST', '/organizations/'.$organizationId.'/projects', ['name' => 'API', 'repositoryUrl' => 'https://github.com/acme/api.git']);
        self::assertResponseStatusCodeSame(201);
    }

    #[Test]
    public function aDuplicatedSlugIsAConflict(): void
    {
        $this->registerUser('ana@example.com');
        $this->logIn('ana@example.com');
        $this->apiRequest('POST', '/organizations', ['name' => 'Acme Corp', 'slug' => 'acme-corp']);

        $this->apiRequest('POST', '/organizations', ['name' => 'Otra', 'slug' => 'acme-corp']);

        self::assertResponseStatusCodeSame(409);
    }

    #[Test]
    public function invalidDataIsAnUnprocessableEntity(): void
    {
        $this->registerUser('ana@example.com');
        $this->logIn('ana@example.com');

        $this->apiRequest('POST', '/organizations', ['name' => 'Acme', 'slug' => 'Slug Inválido!']);
        self::assertResponseStatusCodeSame(422);

        $this->apiRequest('POST', '/organizations', ['name' => 'Acme']);
        self::assertResponseStatusCodeSame(422);

        $this->apiRequest('POST', '/organizations', ['name' => ['no', 'es', 'texto'], 'slug' => 'acme']);
        self::assertResponseStatusCodeSame(422);
    }

    #[Test]
    public function malformedJsonIsABadRequest(): void
    {
        $this->registerUser('ana@example.com');
        $this->logIn('ana@example.com');

        $this->client->request('POST', '/organizations', server: ['CONTENT_TYPE' => 'application/json'], content: '{no es json');

        self::assertResponseStatusCodeSame(400);
    }

    #[Test]
    public function aFormEncodedPostIsRejectedSoAForeignSiteCannotForgeIt(): void
    {
        $this->registerUser('ana@example.com');
        $this->logIn('ana@example.com');

        // Un formulario HTML de otro sitio solo puede enviar este tipo de contenido (petición "simple").
        $this->client->request('POST', '/organizations', ['name' => 'Acme', 'slug' => 'acme']);

        self::assertResponseStatusCodeSame(415);
    }
}
