<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Tests\Support\WebIntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class ProjectsPageTest extends WebIntegrationTestCase
{
    private const REPOSITORY = 'https://github.com/acme/billing-api.git';

    #[Test]
    public function anonymousVisitorsAreSentToTheLogin(): void
    {
        $this->client->request('GET', $this->url(OrganizationId::generate()));

        self::assertResponseRedirects();
        self::assertStringEndsWith('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    #[Test]
    public function aMemberSeesTheProjectsOfItsOrganizationOnly(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $luis = $this->registerUser('luis@example.com');
        $acme = $this->createOrganization('acme');
        $globex = $this->createOrganization('globex');
        $this->addMember($acme, $ana, Role::Admin);
        $this->addMember($globex, $luis, Role::Admin);
        $this->logIn('ana@example.com');
        $this->registerProjectViaApi($acme, 'billing-api');
        $this->switchUser('luis@example.com');
        $this->registerProjectViaApi($globex, 'secreto-de-globex');
        $this->switchUser('ana@example.com');

        $crawler = $this->client->request('GET', $this->url($acme));

        self::assertResponseIsSuccessful();
        $rows = $crawler->filter('[data-project]');
        self::assertCount(1, $rows);
        self::assertStringContainsString('billing-api', $rows->text());
        self::assertStringContainsString(self::REPOSITORY, $rows->text());
        self::assertStringNotContainsString('secreto-de-globex', (string) $this->client->getResponse()->getContent());
    }

    #[Test]
    public function anOrganizationWithoutProjectsShowsTheEmptyState(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');

        $crawler = $this->client->request('GET', $this->url($acme));

        self::assertCount(1, $crawler->filter('[data-empty-state]'));
        self::assertCount(0, $crawler->filter('[data-project]'));
    }

    #[Test]
    public function theRegistrationFormIsOnlyShownToRolesThatCanRegister(): void
    {
        $acme = $this->createOrganization('acme');
        foreach ([Role::Admin, Role::Developer, Role::Viewer] as $role) {
            $email = $role->value.'@example.com';
            $this->addMember($acme, $this->registerUser($email), $role);
        }

        foreach ([Role::Admin->value => 1, Role::Developer->value => 1, Role::Viewer->value => 0] as $roleName => $forms) {
            $this->switchUser($roleName.'@example.com');
            $crawler = $this->client->request('GET', $this->url($acme));

            self::assertResponseIsSuccessful();
            self::assertCount($forms, $crawler->filter('form[action="'.$this->url($acme).'"]'), $roleName);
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

        $this->client->request('GET', $this->url($secret));
        self::assertResponseStatusCodeSame(403);
        $foreign = (string) $this->client->getResponse()->getContent();

        $this->client->request('GET', $this->url(OrganizationId::generate()));
        self::assertResponseStatusCodeSame(403);

        self::assertSame($foreign, (string) $this->client->getResponse()->getContent());
    }

    #[Test]
    public function aDeveloperRegistersAProjectAndSeesItAfterTheRedirect(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Developer);
        $this->logIn('ana@example.com');
        $token = $this->csrfToken($this->url($acme), $this->url($acme));

        $this->client->request('POST', $this->url($acme), ['_csrf_token' => $token, 'name' => 'billing-api', 'repositoryUrl' => self::REPOSITORY]);

        self::assertResponseStatusCodeSame(303);
        self::assertStringEndsWith($this->url($acme), (string) $this->client->getResponse()->headers->get('Location'));
        $crawler = $this->client->request('GET', $this->url($acme));
        self::assertCount(1, $crawler->filter('[data-project]'));
        self::assertStringContainsString('billing-api', $crawler->filter('[data-project]')->text());
    }

    #[Test]
    public function aViewerThatForcesThePostGets403AndNothingIsCreated(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $other = $this->createOrganization('otra');
        $this->addMember($acme, $ana, Role::Viewer);
        $this->addMember($other, $ana, Role::Developer);
        $this->logIn('ana@example.com');
        // En `acme` no se le muestra el formulario, pero el token CSRF es de sesión: lo toma de otra organización
        // donde sí puede registrar. Así el 403 que se comprueba es el de autorización, no el del CSRF.
        $token = $this->csrfToken($this->url($other), $this->url($other));

        $this->client->request('POST', $this->url($acme), ['_csrf_token' => $token, 'name' => 'billing-api', 'repositoryUrl' => self::REPOSITORY]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->projectsViaApi($acme));
    }

    #[Test]
    public function aPostWithoutAValidCsrfTokenCreatesNothing(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');
        $this->client->request('GET', $this->url($acme));

        $this->client->request('POST', $this->url($acme), ['name' => 'billing-api', 'repositoryUrl' => self::REPOSITORY]);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', $this->url($acme), ['_csrf_token' => 'inventado', 'name' => 'billing-api', 'repositoryUrl' => self::REPOSITORY]);
        self::assertResponseStatusCodeSame(403);

        self::assertSame([], $this->projectsViaApi($acme));
    }

    #[Test]
    public function aMemberOfAnotherOrganizationCannotRegisterProjectsHere(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $globex = $this->createOrganization('globex');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');
        $token = $this->csrfToken($this->url($acme), $this->url($acme));

        $this->client->request('POST', $this->url($globex), ['_csrf_token' => $token, 'name' => 'intruso', 'repositoryUrl' => self::REPOSITORY]);

        self::assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function aDuplicatedNameShowsAnInlineErrorAndKeepsTheInput(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');
        $this->registerProjectViaApi($acme, 'billing-api');
        $token = $this->csrfToken($this->url($acme), $this->url($acme));

        $crawler = $this->client->request('POST', $this->url($acme), ['_csrf_token' => $token, 'name' => 'billing-api', 'repositoryUrl' => 'https://github.com/acme/otro.git']);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $crawler->filter('[data-form-error]'));
        self::assertSame('billing-api', $crawler->filter('input[name="name"]')->attr('value'));
        self::assertSame('https://github.com/acme/otro.git', $crawler->filter('input[name="repositoryUrl"]')->attr('value'));
        self::assertCount(1, $this->projectsViaApi($acme));
    }

    #[Test]
    public function aNonHttpsRepositoryUrlShowsAnInlineError(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');
        $token = $this->csrfToken($this->url($acme), $this->url($acme));

        $crawler = $this->client->request('POST', $this->url($acme), ['_csrf_token' => $token, 'name' => 'billing-api', 'repositoryUrl' => 'http://github.com/acme/billing-api.git']);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $crawler->filter('[data-form-error]'));
        self::assertSame([], $this->projectsViaApi($acme));
    }

    #[Test]
    public function aRepositoryOutsideGitHubCannotBeRegistered(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');
        $token = $this->csrfToken($this->url($acme), $this->url($acme));

        $crawler = $this->client->request('POST', $this->url($acme), ['_csrf_token' => $token, 'name' => 'billing-api', 'repositoryUrl' => 'https://gitlab.com/acme/billing-api']);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('GitHub', $crawler->filter('[data-form-error]')->text());
        self::assertSame([], $this->projectsViaApi($acme));
    }

    #[Test]
    public function aProjectNameWithMarkupIsEscaped(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');
        $token = $this->csrfToken($this->url($acme), $this->url($acme));
        $this->client->request('POST', $this->url($acme), ['_csrf_token' => $token, 'name' => '<script>alert(1)</script>', 'repositoryUrl' => self::REPOSITORY]);
        self::assertResponseStatusCodeSame(303);

        $this->client->request('GET', $this->url($acme));

        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    /** Cierra la sesión actual y entra con otro usuario: `/login` redirige si ya hay sesión. */
    private function switchUser(string $email): void
    {
        $this->client->request('GET', '/logout');
        $this->logIn($email);
    }

    /**
     * @return non-empty-string
     */
    private function url(OrganizationId $organizationId): string
    {
        return '/app/organizations/'.$organizationId->value.'/projects';
    }

    private function registerProjectViaApi(OrganizationId $organizationId, string $name): void
    {
        $this->apiRequest('POST', '/organizations/'.$organizationId->value.'/projects', ['name' => $name, 'repositoryUrl' => self::REPOSITORY]);
        self::assertResponseStatusCodeSame(201);
    }

    /**
     * @return list<mixed>
     */
    private function projectsViaApi(OrganizationId $organizationId): array
    {
        $this->apiRequest('GET', '/organizations/'.$organizationId->value.'/projects');
        $projects = $this->jsonResponse()['projects'] ?? null;
        self::assertIsArray($projects);

        return array_values($projects);
    }
}
