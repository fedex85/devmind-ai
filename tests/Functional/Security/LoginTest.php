<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Tests\Support\WebIntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class LoginTest extends WebIntegrationTestCase
{
    #[Test]
    public function theLoginPageIsPublicAndCarriesACsrfToken(): void
    {
        $crawler = $this->client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('input[name="_csrf_token"]'));
        self::assertCount(1, $crawler->filter('input[name="_username"]'));
        self::assertCount(1, $crawler->filter('input[name="_password"][type="password"]'));
    }

    #[Test]
    public function theLoginPageLoadsTheStylesheetAndTheImportMap(): void
    {
        $this->client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('/assets/styles/app', $html);
        self::assertStringContainsString('type="importmap"', $html);
    }

    #[Test]
    public function anonymousVisitorsAreSentToTheLogin(): void
    {
        $this->client->request('GET', '/me');

        $this->assertRedirectsToLogin();
    }

    #[Test]
    public function healthRemainsPublic(): void
    {
        $this->client->request('GET', '/health');

        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function validCredentialsStartASessionForThatUser(): void
    {
        $id = $this->registerUser('ana@example.com', self::PASSWORD);

        $this->logIn('ana@example.com', self::PASSWORD);
        $this->client->request('GET', '/me');

        self::assertResponseIsSuccessful();
        $payload = $this->jsonResponse();
        self::assertSame('ana@example.com', $payload['email']);
        self::assertSame($id->value, $payload['id']);
        self::assertArrayNotHasKey('password', $payload);
        self::assertArrayNotHasKey('passwordHash', $payload);
    }

    #[Test]
    public function theEmailIsMatchedIgnoringCase(): void
    {
        $this->registerUser('ana@example.com', self::PASSWORD);

        $this->logIn('ANA@Example.COM', self::PASSWORD);
        $this->client->request('GET', '/me');

        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function aWrongPasswordDoesNotAuthenticate(): void
    {
        $this->registerUser('ana@example.com', self::PASSWORD);

        $this->logIn('ana@example.com', 'otra contraseña distinta');
        $this->client->request('GET', '/me');

        $this->assertRedirectsToLogin();
    }

    #[Test]
    public function anUnknownUserAndAWrongPasswordLookTheSameToTheVisitor(): void
    {
        $this->registerUser('ana@example.com', self::PASSWORD);

        $this->logIn('ana@example.com', 'otra contraseña distinta');
        $wrongPassword = $this->client->followRedirect()->filter('[data-login-error]')->text();

        $this->logIn('nadie@example.com', 'otra contraseña distinta');
        $unknownUser = $this->client->followRedirect()->filter('[data-login-error]')->text();

        // No se revela qué emails existen (OWASP A07).
        self::assertSame($wrongPassword, $unknownUser);
    }

    #[Test]
    public function aPostWithoutCsrfTokenIsRejected(): void
    {
        $this->registerUser('ana@example.com', self::PASSWORD);

        $this->client->request('POST', '/login', ['_username' => 'ana@example.com', '_password' => self::PASSWORD]);
        $this->client->request('GET', '/me');

        $this->assertRedirectsToLogin();
    }

    #[Test]
    public function repeatedFailuresBlockEvenTheCorrectPassword(): void
    {
        $this->registerUser('ana@example.com', self::PASSWORD);

        for ($attempt = 0; $attempt < 5; ++$attempt) {
            $this->logIn('ana@example.com', 'contraseña incorrecta '.$attempt);
        }

        $this->logIn('ana@example.com', self::PASSWORD);
        $this->client->request('GET', '/me');

        $this->assertRedirectsToLogin();
    }

    #[Test]
    public function loggingOutEndsTheSession(): void
    {
        $this->registerUser('ana@example.com', self::PASSWORD);
        $this->logIn('ana@example.com', self::PASSWORD);

        $this->client->request('GET', '/logout');
        $this->client->request('GET', '/me');

        $this->assertRedirectsToLogin();
    }

    #[Test]
    public function anAuthenticatedUserVisitingTheLoginIsSentToTheHome(): void
    {
        $this->registerUser('ana@example.com', self::PASSWORD);
        $this->logIn('ana@example.com', self::PASSWORD);

        $this->client->request('GET', '/login');

        self::assertResponseRedirects();
        self::assertStringEndsWith('/app', $this->location());
    }

    #[Test]
    public function aSuccessfulLoginLandsOnTheHome(): void
    {
        $this->registerUser('ana@example.com', self::PASSWORD);

        $this->logIn('ana@example.com', self::PASSWORD);

        self::assertResponseRedirects();
        self::assertStringEndsWith('/app', $this->location());
    }

    private function assertRedirectsToLogin(): void
    {
        self::assertResponseRedirects();
        self::assertStringEndsWith('/login', $this->location());
    }

    private function location(): string
    {
        return (string) $this->client->getResponse()->headers->get('Location');
    }
}
