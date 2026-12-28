<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Organization\Domain\Organization;
use App\Organization\Domain\Role;
use App\Tests\Support\WebIntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class HomeTest extends WebIntegrationTestCase
{
    private const CREATE_ACTION = '/app/organizations';

    #[Test]
    public function anonymousVisitorsAreSentToTheLogin(): void
    {
        $this->client->request('GET', '/app');

        self::assertResponseRedirects();
        self::assertStringEndsWith('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    #[Test]
    public function theRootAddressLeadsToTheApplication(): void
    {
        $this->client->request('GET', '/');
        self::assertStringEndsWith('/login', (string) $this->client->getResponse()->headers->get('Location'));

        $this->registerUser('ana@example.com');
        $this->logIn('ana@example.com');
        $this->client->request('GET', '/');

        self::assertResponseRedirects();
        self::assertStringEndsWith('/app', (string) $this->client->getResponse()->headers->get('Location'));
    }

    #[Test]
    public function aUserWithoutOrganizationsSeesTheEmptyStateAndTheCreationForm(): void
    {
        $this->registerUser('ana@example.com');
        $this->logIn('ana@example.com');

        $crawler = $this->client->request('GET', '/app');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('[data-empty-state]'));
        self::assertCount(0, $crawler->filter('[data-organization]'));
        self::assertCount(1, $crawler->filter('form[action="'.self::CREATE_ACTION.'"] input[name="slug"]'));
    }

    #[Test]
    public function aUserSeesItsOrganizationsWithItsRoleAndNeverThoseOfOthers(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $luis = $this->registerUser('luis@example.com');
        $acme = $this->createOrganization('acme');
        $zeta = $this->createOrganization('zeta');
        $secret = $this->createOrganization('secreto');
        $this->addMember($acme, $ana, Role::Admin);
        $this->addMember($zeta, $ana, Role::Viewer);
        $this->addMember($secret, $luis, Role::Admin);
        $this->logIn('ana@example.com');

        $crawler = $this->client->request('GET', '/app');

        self::assertResponseIsSuccessful();
        $items = $crawler->filter('[data-organization]');
        self::assertCount(2, $items);
        self::assertStringContainsString('Acme', $items->eq(0)->text());
        self::assertStringContainsString('admin', $items->eq(0)->text());
        self::assertStringContainsString('Zeta', $items->eq(1)->text());
        self::assertStringContainsString('viewer', $items->eq(1)->text());
        self::assertSame('/app/organizations/'.$acme->value, $items->eq(0)->filter('a')->attr('href'));
        self::assertStringNotContainsString('Secreto', (string) $this->client->getResponse()->getContent());
    }

    #[Test]
    public function creatingAnOrganizationMakesTheUserItsAdministrator(): void
    {
        $this->registerUser('ana@example.com');
        $this->logIn('ana@example.com');
        $token = $this->csrfToken('/app', self::CREATE_ACTION);

        $this->client->request('POST', self::CREATE_ACTION, ['_csrf_token' => $token, 'name' => 'Mi Equipo', 'slug' => 'mi-equipo']);

        self::assertResponseStatusCodeSame(303);
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertMatchesRegularExpression('#/app/organizations/[0-9a-f-]{36}$#', $location);

        $dashboard = $this->client->request('GET', $location);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Mi Equipo', $dashboard->filter('h1')->text());
        self::assertSame('admin', trim($dashboard->filter('[data-role]')->text()));

        $crawler = $this->client->request('GET', '/app');
        $items = $crawler->filter('[data-organization]');
        self::assertCount(1, $items);
        self::assertStringContainsString('Mi Equipo', $items->text());
        self::assertStringContainsString('admin', $items->text());
    }

    #[Test]
    public function aDuplicatedSlugShowsAnInlineErrorAndKeepsTheInput(): void
    {
        $this->registerUser('ana@example.com');
        $this->createOrganization('acme');
        $this->logIn('ana@example.com');
        $token = $this->csrfToken('/app', self::CREATE_ACTION);

        $crawler = $this->client->request('POST', self::CREATE_ACTION, ['_csrf_token' => $token, 'name' => 'Otra Acme', 'slug' => 'acme']);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $crawler->filter('[data-form-error]'));
        self::assertSame('Otra Acme', $crawler->filter('input[name="name"]')->attr('value'));
        self::assertSame('acme', $crawler->filter('input[name="slug"]')->attr('value'));
    }

    #[Test]
    public function anInvalidSlugShowsAnInlineError(): void
    {
        $this->registerUser('ana@example.com');
        $this->logIn('ana@example.com');
        $token = $this->csrfToken('/app', self::CREATE_ACTION);

        $crawler = $this->client->request('POST', self::CREATE_ACTION, ['_csrf_token' => $token, 'name' => 'Mi Equipo', 'slug' => 'Mi Equipo!']);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $crawler->filter('[data-form-error]'));
        self::assertSame(0, $this->organizationCount());
    }

    #[Test]
    public function aPostWithoutAValidCsrfTokenCreatesNothing(): void
    {
        $this->registerUser('ana@example.com');
        $this->logIn('ana@example.com');
        $this->client->request('GET', '/app');

        $this->client->request('POST', self::CREATE_ACTION, ['name' => 'Mi Equipo', 'slug' => 'mi-equipo']);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', self::CREATE_ACTION, ['_csrf_token' => 'inventado', 'name' => 'Mi Equipo', 'slug' => 'mi-equipo']);
        self::assertResponseStatusCodeSame(403);

        self::assertSame(0, $this->organizationCount());
    }

    #[Test]
    public function anonymousPostsAreSentToTheLoginAndCreateNothing(): void
    {
        $this->client->request('POST', self::CREATE_ACTION, ['name' => 'Mi Equipo', 'slug' => 'mi-equipo']);

        self::assertResponseRedirects();
        self::assertStringEndsWith('/login', (string) $this->client->getResponse()->headers->get('Location'));
        self::assertSame(0, $this->organizationCount());
    }

    private function organizationCount(): int
    {
        $this->entityManager->clear();

        return $this->entityManager->getRepository(Organization::class)->count([]);
    }
}
