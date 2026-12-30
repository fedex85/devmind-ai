<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Organization\Domain\Role;
use App\Tests\Support\WebIntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Todas las páginas de una organización comparten la barra lateral: nunca se «sale» del diseño al navegar.
 */
final class OrganizationLayoutTest extends WebIntegrationTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pages(): iterable
    {
        yield 'resumen' => ['', 'dashboard'];
        yield 'proyectos' => ['/projects', 'projects'];
        yield 'incidencias' => ['/incidents', 'incidents'];
        yield 'miembros' => ['/members', 'members'];
        yield 'detalle de un proyecto' => ['/projects/{project}', 'projects'];
        yield 'calidad de un proyecto' => ['/projects/{project}/quality', 'projects'];
    }

    #[Test]
    #[DataProvider('pages')]
    public function everyOrganizationPageShowsTheSidebarAndMarksWhereYouAre(string $suffix, string $current): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');
        $this->apiRequest('POST', '/organizations/'.$acme->value.'/projects', ['name' => 'billing-api', 'repositoryUrl' => 'https://github.com/acme/billing-api.git']);
        self::assertResponseStatusCodeSame(201);
        $projectId = (string) $this->jsonResponse()['id'];
        $base = '/app/organizations/'.$acme->value;

        $crawler = $this->client->request('GET', $base.str_replace('{project}', $projectId, $suffix));

        self::assertResponseIsSuccessful();
        $sidebar = $crawler->filter('nav[aria-label="Secciones"]');
        self::assertCount(1, $sidebar);
        self::assertSame($base, $sidebar->filter('a[data-link="dashboard"]')->attr('href'));
        self::assertSame($base.'/projects', $sidebar->filter('a[data-link="projects"]')->attr('href'));
        self::assertSame($base.'/incidents', $sidebar->filter('a[data-link="incidents"]')->attr('href'));
        self::assertSame($base.'/members', $sidebar->filter('a[data-link="members"]')->attr('href'));
        self::assertSame($current, $sidebar->filter('a[aria-current="page"]')->attr('data-link'));
        self::assertCount(4, $sidebar->filter('[data-sidebar-stage]'));
        self::assertStringContainsString('activa', $sidebar->filter('[data-sidebar-stage="quality"]')->text());
        self::assertStringContainsString('Fase 8', $sidebar->filter('[data-sidebar-stage="tests"]')->text());
    }

    #[Test]
    public function aViewerDoesNotSeeTheMembersLinkOnAnyPage(): void
    {
        $luis = $this->registerUser('luis@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $luis, Role::Viewer);
        $this->logIn('luis@example.com');

        $crawler = $this->client->request('GET', '/app/organizations/'.$acme->value.'/projects');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('nav[aria-label="Secciones"] a[data-link="members"]'));
    }
}
