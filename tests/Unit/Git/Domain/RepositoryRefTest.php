<?php

declare(strict_types=1);

namespace App\Tests\Unit\Git\Domain;

use App\Git\Domain\RepositoryRef;
use App\Git\Domain\UnsupportedRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RepositoryRefTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function validUrls(): iterable
    {
        yield 'url simple' => ['https://github.com/acme/billing-api'];
        yield 'con .git' => ['https://github.com/acme/billing-api.git'];
        yield 'con barra final' => ['https://github.com/acme/billing-api/'];
        yield 'con espacios alrededor' => ['  https://github.com/acme/billing-api  '];
    }

    #[Test]
    #[DataProvider('validUrls')]
    public function extractsOwnerAndNameFromAGitHubUrl(string $url): void
    {
        $ref = RepositoryRef::fromUrl($url);

        self::assertSame('acme', $ref->owner);
        self::assertSame('billing-api', $ref->name);
        self::assertSame('acme/billing-api', (string) $ref);
    }

    #[Test]
    public function keepsDotsUnderscoresAndDashesInNames(): void
    {
        $ref = RepositoryRef::fromUrl('https://github.com/my-org_1/my.repo_name-2.git');

        self::assertSame('my-org_1', $ref->owner);
        self::assertSame('my.repo_name-2', $ref->name);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsupportedUrls(): iterable
    {
        yield 'otro proveedor' => ['https://gitlab.com/acme/billing-api'];
        yield 'http sin cifrar' => ['http://github.com/acme/billing-api'];
        yield 'ssh' => ['git@github.com:acme/billing-api.git'];
        yield 'sin repositorio' => ['https://github.com/acme'];
        yield 'ruta más profunda' => ['https://github.com/acme/billing-api/tree/main'];
        yield 'dominio ajeno que contiene github.com' => ['https://evil.com/github.com/acme/billing-api'];
        yield 'subdominio ajeno' => ['https://github.com.evil.com/acme/billing-api'];
        yield 'credenciales embebidas' => ['https://token@github.com/acme/billing-api'];
        yield 'propietario con puntos relativos' => ['https://github.com/../billing-api'];
        yield 'repositorio con puntos relativos' => ['https://github.com/acme/..'];
        yield 'vacía' => [''];
    }

    #[Test]
    #[DataProvider('unsupportedUrls')]
    public function rejectsAnythingThatIsNotAGitHubHttpsRepositoryUrl(string $url): void
    {
        $this->expectException(UnsupportedRepository::class);

        RepositoryRef::fromUrl($url);
    }

    #[Test]
    public function theRejectionIsAUserFacingInvalidArgumentThatDoesNotEchoTheUrl(): void
    {
        try {
            RepositoryRef::fromUrl('https://gitlab.com/acme/secreto');
            self::fail('Debía rechazarse la URL.');
        } catch (UnsupportedRepository $error) {
            self::assertInstanceOf(\InvalidArgumentException::class, $error);
            self::assertStringNotContainsString('secreto', $error->getMessage());
            self::assertStringContainsString('GitHub', $error->getMessage());
        }
    }
}
