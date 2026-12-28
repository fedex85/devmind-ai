<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Tests\Support\WebIntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class ProjectsApiTest extends WebIntegrationTestCase
{
    private const URL = 'https://github.com/acme/api.git';

    #[Test]
    public function anAnonymousClientGetsAJson401(): void
    {
        $organizationId = $this->createOrganization('acme');

        $this->apiRequest('GET', '/organizations/'.$organizationId->value.'/projects');

        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('content-type', 'application/json');
    }

    #[Test]
    public function aDeveloperRegistersAProjectAndEveryMemberCanListIt(): void
    {
        $organizationId = $this->createOrganization('acme');
        $developer = $this->registerUser('dev@example.com');
        $viewer = $this->registerUser('viewer@example.com');
        $this->addMember($organizationId, $developer, Role::Developer);
        $this->addMember($organizationId, $viewer, Role::Viewer);

        $this->logIn('dev@example.com');
        $this->apiRequest('POST', '/organizations/'.$organizationId->value.'/projects', ['name' => 'API de pagos', 'repositoryUrl' => self::URL]);
        self::assertResponseStatusCodeSame(201);

        $this->client->request('GET', '/logout');
        $this->logIn('viewer@example.com');
        $this->apiRequest('GET', '/organizations/'.$organizationId->value.'/projects');

        self::assertResponseIsSuccessful();
        $projects = $this->jsonResponse()['projects'];
        self::assertIsArray($projects);
        self::assertCount(1, $projects);
        self::assertSame('API de pagos', $projects[0]['name']);
        self::assertSame(self::URL, $projects[0]['repositoryUrl']);
        self::assertArrayHasKey('id', $projects[0]);
        self::assertArrayHasKey('createdAt', $projects[0]);
    }

    #[Test]
    public function aViewerCannotRegisterProjects(): void
    {
        $organizationId = $this->createOrganization('acme');
        $viewer = $this->registerUser('viewer@example.com');
        $this->addMember($organizationId, $viewer, Role::Viewer);
        $this->logIn('viewer@example.com');

        $this->apiRequest('POST', '/organizations/'.$organizationId->value.'/projects', ['name' => 'API', 'repositoryUrl' => self::URL]);

        self::assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function aMemberOfAnotherOrganizationCannotReadOrWrite(): void
    {
        $acme = $this->createOrganization('acme');
        $globex = $this->createOrganization('globex');
        $adminOfAcme = $this->registerUser('admin@acme.com');
        $this->addMember($acme, $adminOfAcme, Role::Admin);
        $this->logIn('admin@acme.com');

        $this->apiRequest('GET', '/organizations/'.$globex->value.'/projects');
        self::assertResponseStatusCodeSame(403);

        $this->apiRequest('POST', '/organizations/'.$globex->value.'/projects', ['name' => 'API', 'repositoryUrl' => self::URL]);
        self::assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function aForeignOrganizationAndANonExistentOneAreIndistinguishable(): void
    {
        $acme = $this->createOrganization('acme');
        $globex = $this->createOrganization('globex');
        $adminOfAcme = $this->registerUser('admin@acme.com');
        $this->addMember($acme, $adminOfAcme, Role::Admin);
        $this->logIn('admin@acme.com');

        $this->apiRequest('GET', '/organizations/'.$globex->value.'/projects');
        $foreign = [$this->client->getResponse()->getStatusCode(), $this->client->getResponse()->getContent()];

        $this->apiRequest('GET', '/organizations/'.OrganizationId::generate()->value.'/projects');
        $missing = [$this->client->getResponse()->getStatusCode(), $this->client->getResponse()->getContent()];

        // Un atacante no puede averiguar qué organizaciones existen.
        self::assertSame($foreign, $missing);
    }

    #[Test]
    public function projectsOfOtherOrganizationsNeverAppearInTheList(): void
    {
        $acme = $this->createOrganization('acme');
        $globex = $this->createOrganization('globex');
        $adminOfAcme = $this->registerUser('admin@acme.com');
        $adminOfGlobex = $this->registerUser('admin@globex.com');
        $this->addMember($acme, $adminOfAcme, Role::Admin);
        $this->addMember($globex, $adminOfGlobex, Role::Admin);

        $this->logIn('admin@globex.com');
        $this->apiRequest('POST', '/organizations/'.$globex->value.'/projects', ['name' => 'Secreto de Globex', 'repositoryUrl' => self::URL]);
        $this->client->request('GET', '/logout');

        $this->logIn('admin@acme.com');
        $this->apiRequest('GET', '/organizations/'.$acme->value.'/projects');

        self::assertResponseIsSuccessful();
        self::assertSame([], $this->jsonResponse()['projects']);
    }

    #[Test]
    public function aDuplicatedNameIsAConflictAndAnInsecureUrlIsUnprocessable(): void
    {
        $organizationId = $this->createOrganization('acme');
        $admin = $this->registerUser('admin@example.com');
        $this->addMember($organizationId, $admin, Role::Admin);
        $this->logIn('admin@example.com');
        $uri = '/organizations/'.$organizationId->value.'/projects';

        $this->apiRequest('POST', $uri, ['name' => 'API', 'repositoryUrl' => self::URL]);
        self::assertResponseStatusCodeSame(201);

        $this->apiRequest('POST', $uri, ['name' => 'API', 'repositoryUrl' => self::URL]);
        self::assertResponseStatusCodeSame(409);

        $this->apiRequest('POST', $uri, ['name' => 'Otro', 'repositoryUrl' => 'http://inseguro.example/repo.git']);
        self::assertResponseStatusCodeSame(422);
    }

    #[Test]
    public function aMalformedOrganizationIdIsNotFound(): void
    {
        $this->registerUser('ana@example.com');
        $this->logIn('ana@example.com');

        $this->apiRequest('GET', '/organizations/no-es-un-uuid/projects');

        self::assertResponseStatusCodeSame(404);
    }
}
