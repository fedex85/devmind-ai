<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Tests\Support\WebIntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class ErrorPagesTest extends WebIntegrationTestCase
{
    #[Test]
    public function anUnknownWebRouteShowsTheNotFoundPage(): void
    {
        $this->registerUser('ana@example.com');
        $this->logIn('ana@example.com');

        $crawler = $this->client->request('GET', '/app/no-existe');

        self::assertResponseStatusCodeSame(404);
        self::assertCount(1, $crawler->filter('[data-error="404"]'));
    }

    #[Test]
    public function aRejectedCsrfTokenShowsTheForbiddenPage(): void
    {
        $this->registerUser('ana@example.com');
        $this->logIn('ana@example.com');

        $crawler = $this->client->request('POST', '/app/organizations', ['name' => 'Mi Equipo', 'slug' => 'mi-equipo']);

        self::assertResponseStatusCodeSame(403);
        self::assertCount(1, $crawler->filter('[data-error="403"]'));
    }

    #[Test]
    public function theErrorPagesDoNotLeakTheReasonOfTheRejection(): void
    {
        $this->registerUser('ana@example.com');
        $this->logIn('ana@example.com');

        $this->client->request('POST', '/app/organizations', ['name' => 'Mi Equipo', 'slug' => 'mi-equipo']);

        self::assertStringNotContainsString('CSRF', (string) $this->client->getResponse()->getContent());
    }
}
