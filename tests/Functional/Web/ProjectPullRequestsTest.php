<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Git\Domain\RepositoryUnavailable;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectId;
use App\Project\Infrastructure\Persistence\Doctrine\DoctrineProjectRepository;
use App\Tests\Support\FakePullRequestReader;
use App\Tests\Support\WebIntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class ProjectPullRequestsTest extends WebIntegrationTestCase
{
    private OrganizationId $acme;
    private ProjectId $projectId;
    private FakePullRequestReader $reader;

    protected function setUp(): void
    {
        parent::setUp();

        $reader = self::getContainer()->get(FakePullRequestReader::class);
        self::assertInstanceOf(FakePullRequestReader::class, $reader);
        $this->reader = $reader;

        $this->acme = $this->createOrganization('acme');
        $this->addMember($this->acme, $this->registerUser('admin@example.com'), Role::Admin);
        $this->addMember($this->acme, $this->registerUser('viewer@example.com'), Role::Viewer);
        $this->logIn('admin@example.com');
        $this->projectId = ProjectId::generate();
        (new DoctrineProjectRepository($this->entityManager))->save(
            Project::register($this->projectId, $this->acme, 'billing-api', 'https://github.com/acme/billing-api', new \DateTimeImmutable()),
        );
    }

    #[Test]
    public function theProjectLinksToItsPullRequests(): void
    {
        $crawler = $this->client->request('GET', $this->projectUrl());

        self::assertCount(1, $crawler->filter('a[href="'.$this->pageUrl().'"]'));
    }

    #[Test]
    public function aViewerSeesTheOpenPullRequestsEscapedAndLinkedToGitHub(): void
    {
        $this->reader->put(48, 'Añade <b>descuentos</b>', draft: true);
        $this->reader->put(47);
        $this->switchUser('viewer@example.com');

        $crawler = $this->client->request('GET', $this->pageUrl());

        self::assertResponseIsSuccessful();
        self::assertSame(['48', '47'], $crawler->filter('[data-pull-request]')->extract(['data-pull-request']));
        $first = $crawler->filter('[data-pull-request="48"]');
        self::assertStringContainsString('Añade <b>descuentos</b>', $first->text());
        self::assertCount(0, $first->filter('b'));
        self::assertCount(1, $first->filter('[data-draft]'));
        self::assertCount(0, $crawler->filter('[data-pull-request="47"] [data-draft]'));
        self::assertSame('https://github.com/acme/billing-api/pull/48', $first->filter('a')->attr('href'));
    }

    #[Test]
    public function withoutOpenPullRequestsThePageSaysSo(): void
    {
        $crawler = $this->client->request('GET', $this->pageUrl());

        self::assertCount(1, $crawler->filter('[data-empty-state]'));
        self::assertCount(0, $crawler->filter('[role="alert"]'));
    }

    #[Test]
    public function ifGitHubFailsTheReasonIsShown(): void
    {
        $this->reader->failure = RepositoryUnavailable::rateLimited();

        $crawler = $this->client->request('GET', $this->pageUrl());

        self::assertResponseIsSuccessful();
        self::assertStringContainsString(RepositoryUnavailable::rateLimited()->getMessage(), $crawler->filter('[role="alert"]')->text());
        self::assertCount(0, $crawler->filter('[data-empty-state]'));
    }

    #[Test]
    public function anUnknownProjectIsNotFoundAndAForeignOrganizationIsForbidden(): void
    {
        $this->client->request('GET', '/app/organizations/'.$this->acme->value.'/projects/'.ProjectId::generate()->value.'/pull-requests');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/app/organizations/'.$this->createOrganization('otra')->value.'/projects/'.$this->projectId->value.'/pull-requests');
        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->reader->asked);
    }

    private function projectUrl(): string
    {
        return '/app/organizations/'.$this->acme->value.'/projects/'.$this->projectId->value;
    }

    private function pageUrl(): string
    {
        return $this->projectUrl().'/pull-requests';
    }
}
