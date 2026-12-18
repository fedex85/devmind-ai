<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Tests\Support\WebIntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class OrganizationDashboardTest extends WebIntegrationTestCase
{
    #[Test]
    public function anonymousVisitorsAreSentToTheLogin(): void
    {
        $this->client->request('GET', '/app/organizations/'.OrganizationId::generate()->value);

        self::assertResponseRedirects();
        self::assertStringEndsWith('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    #[Test]
    public function aMemberSeesTheFiguresTheRoleAndTheRecentActivity(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $luis = $this->registerUser('luis@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->addMember($acme, $luis, Role::Viewer);
        $this->logIn('ana@example.com');
        $this->apiRequest('POST', '/organizations/'.$acme->value.'/projects', ['name' => 'billing-api', 'repositoryUrl' => 'https://github.com/acme/billing-api.git']);
        self::assertResponseStatusCodeSame(201);

        $crawler = $this->client->request('GET', '/app/organizations/'.$acme->value);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Acme', $crawler->filter('h1')->text());
        self::assertSame('admin', trim($crawler->filter('[data-role]')->text()));
        self::assertSame('/app/organizations/'.$acme->value.'/projects', $crawler->filter('a[data-link="projects"]')->attr('href'));
        self::assertSame('/app/organizations/'.$acme->value.'/members', $crawler->filter('a[data-link="members"]')->attr('href'));
        self::assertSame('1', trim($crawler->filter('[data-metric="projects"] [data-value]')->text()));
        self::assertSame('1', trim($crawler->filter('[data-metric="members-admin"] [data-value]')->text()));
        self::assertSame('0', trim($crawler->filter('[data-metric="members-developer"] [data-value]')->text()));
        self::assertSame('1', trim($crawler->filter('[data-metric="members-viewer"] [data-value]')->text()));
        $activity = $crawler->filter('[data-activity]');
        self::assertCount(1, $activity);
        self::assertStringContainsString('billing-api', $activity->text());
        self::assertStringContainsString('project.registered', $activity->text());
    }

    #[Test]
    public function aViewerAlsoSeesTheDashboard(): void
    {
        $luis = $this->registerUser('luis@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $luis, Role::Viewer);
        $this->logIn('luis@example.com');

        $crawler = $this->client->request('GET', '/app/organizations/'.$acme->value);

        self::assertResponseIsSuccessful();
        self::assertSame('viewer', trim($crawler->filter('[data-role]')->text()));
        self::assertCount(0, $crawler->filter('a[data-link="members"]'));
        self::assertCount(0, $crawler->filter('[data-activity]'));
        self::assertCount(1, $crawler->filter('[data-empty-activity]'));
    }

    #[Test]
    public function theQualityCoverageAndSecurityCardsAreHonestlyEmptyUntilPhaseFive(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');

        $crawler = $this->client->request('GET', '/app/organizations/'.$acme->value);

        $cards = $crawler->filter('[data-empty-card]');
        self::assertCount(3, $cards);
        foreach ($cards as $card) {
            self::assertStringContainsString('Disponible con la Fase 5', $card->textContent);
        }
    }

    #[Test]
    public function aForeignAndANonexistentOrganizationProduceTheSame403(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $luis = $this->registerUser('luis@example.com');
        $acme = $this->createOrganization('acme');
        $secret = $this->createOrganization('secreto');
        $this->addMember($acme, $ana, Role::Admin);
        $this->addMember($secret, $luis, Role::Admin);
        $this->logIn('ana@example.com');

        $this->client->request('GET', '/app/organizations/'.$secret->value);
        self::assertResponseStatusCodeSame(403);
        $foreign = (string) $this->client->getResponse()->getContent();

        $crawler = $this->client->request('GET', '/app/organizations/'.OrganizationId::generate()->value);
        self::assertResponseStatusCodeSame(403);
        $nonexistent = (string) $this->client->getResponse()->getContent();

        self::assertCount(1, $crawler->filter('[data-error="403"]'));
        self::assertSame($foreign, $nonexistent);
        self::assertStringNotContainsString('Secreto', $foreign);
    }

    #[Test]
    public function aMalformedIdentifierIsANotFound(): void
    {
        $this->registerUser('ana@example.com');
        $this->logIn('ana@example.com');

        $crawler = $this->client->request('GET', '/app/organizations/no-es-un-uuid');

        self::assertResponseStatusCodeSame(404);
        self::assertCount(1, $crawler->filter('[data-error="404"]'));
    }

    #[Test]
    public function aProjectNameWithMarkupIsEscapedInTheActivity(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');
        $this->apiRequest('POST', '/organizations/'.$acme->value.'/projects', ['name' => '<script>alert(1)</script>', 'repositoryUrl' => 'https://github.com/acme/xss.git']);
        self::assertResponseStatusCodeSame(201);

        $this->client->request('GET', '/app/organizations/'.$acme->value);

        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }
}
