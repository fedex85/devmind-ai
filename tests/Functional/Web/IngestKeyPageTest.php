<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Incident\Domain\IngestKeySecret;
use App\Incident\Infrastructure\Persistence\Doctrine\DoctrineIngestKeyRepository;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Project\Domain\ProjectId;
use App\Tests\Support\WebIntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class IngestKeyPageTest extends WebIntegrationTestCase
{
    private OrganizationId $acme;
    private ProjectId $projectId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->acme = $this->createOrganization('acme');
        foreach ([Role::Admin, Role::Developer] as $role) {
            $this->addMember($this->acme, $this->registerUser($role->value.'@example.com'), $role);
        }
        $this->logIn('admin@example.com');
        $this->apiRequest('POST', '/organizations/'.$this->acme->value.'/projects', ['name' => 'billing-api', 'repositoryUrl' => 'https://github.com/acme/billing-api']);
        $this->projectId = ProjectId::fromString((string) $this->jsonResponse()['id']);
    }

    #[Test]
    public function anAdminGeneratesTheKeyAndSeesItOnlyOnce(): void
    {
        $token = $this->csrfToken($this->pageUrl(), $this->pageUrl());

        $crawler = $this->client->request('POST', $this->pageUrl(), ['_csrf_token' => $token]);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        $secret = trim($crawler->filter('[data-secret]')->text());
        self::assertNotNull($this->keys()->ofSecret(IngestKeySecret::fromString($secret)));

        $crawler = $this->client->request('GET', $this->pageUrl());
        self::assertCount(0, $crawler->filter('[data-secret]'));
        self::assertCount(1, $crawler->filter('a[href="/openapi.yaml"]'));
        self::assertStringNotContainsString($secret, (string) $this->client->getResponse()->getContent());
        self::assertStringContainsString(substr($secret, -4), $crawler->filter('[data-key-hint]')->text());
    }

    #[Test]
    public function anAdminRevokesTheKey(): void
    {
        $this->client->request('POST', $this->pageUrl(), ['_csrf_token' => $this->csrfToken($this->pageUrl(), $this->pageUrl())]);
        $token = $this->csrfToken($this->pageUrl(), $this->pageUrl().'/revoke');

        $this->client->request('POST', $this->pageUrl().'/revoke', ['_csrf_token' => $token]);

        self::assertResponseStatusCodeSame(303);
        self::assertNull($this->keys()->ofProject($this->acme, $this->projectId));
        $crawler = $this->client->request('GET', $this->pageUrl());
        self::assertCount(0, $crawler->filter('[data-key-hint]'));
    }

    #[Test]
    public function onlyAdminsSeeTheLinkAndThePage(): void
    {
        $projectUrl = '/app/organizations/'.$this->acme->value.'/projects/'.$this->projectId->value;
        $crawler = $this->client->request('GET', $projectUrl);
        self::assertCount(1, $crawler->filter('a[href="'.$this->pageUrl().'"]'));

        $this->client->request('GET', '/logout');
        $this->logIn('developer@example.com');
        $crawler = $this->client->request('GET', $projectUrl);
        self::assertCount(0, $crawler->filter('a[href="'.$this->pageUrl().'"]'));

        $this->client->request('GET', $this->pageUrl());
        self::assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function withoutAValidCsrfTokenNothingChanges(): void
    {
        $this->client->request('POST', $this->pageUrl(), ['_csrf_token' => 'inventado']);
        self::assertResponseStatusCodeSame(403);

        self::assertNull($this->keys()->ofProject($this->acme, $this->projectId));
    }

    #[Test]
    public function aProjectThatDoesNotExistIsNotFound(): void
    {
        $this->client->request('GET', str_replace($this->projectId->value, ProjectId::generate()->value, $this->pageUrl()));

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return non-empty-string
     */
    private function pageUrl(): string
    {
        return '/app/organizations/'.$this->acme->value.'/projects/'.$this->projectId->value.'/ingest-key';
    }

    private function keys(): DoctrineIngestKeyRepository
    {
        $this->entityManager->clear();

        return new DoctrineIngestKeyRepository($this->entityManager);
    }
}
