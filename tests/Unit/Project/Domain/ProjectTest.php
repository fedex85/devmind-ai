<?php

declare(strict_types=1);

namespace App\Tests\Unit\Project\Domain;

use App\Organization\Domain\OrganizationId;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ProjectTest extends TestCase
{
    #[Test]
    public function registersAProjectBelongingToAnOrganization(): void
    {
        $id = ProjectId::generate();
        $organizationId = OrganizationId::generate();
        $createdAt = new \DateTimeImmutable('2026-12-18T10:00:00+00:00');

        $project = Project::register($id, $organizationId, '  API de pagos ', 'https://github.com/acme/payments.git', $createdAt);

        self::assertTrue($project->id()->equals($id));
        self::assertTrue($project->organizationId()->equals($organizationId));
        self::assertSame('API de pagos', $project->name());
        self::assertSame('https://github.com/acme/payments.git', $project->repositoryUrl());
        self::assertSame($createdAt, $project->createdAt());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidRepositoryUrls(): iterable
    {
        yield 'vacía' => [''];
        yield 'no es una URL' => ['esto no es una url'];
        yield 'http sin cifrar' => ['http://github.com/acme/payments.git'];
        yield 'protocolo ftp' => ['ftp://github.com/acme/payments.git'];
        yield 'protocolo file' => ['file:///etc/passwd'];
        yield 'credenciales en la URL' => ['https://usuario:token@github.com/acme/payments.git'];
        yield 'solo usuario en la URL' => ['https://token@github.com/acme/payments.git'];
        yield 'demasiado larga' => ['https://github.com/'.str_repeat('a', 250)];
    }

    #[Test]
    #[DataProvider('invalidRepositoryUrls')]
    public function rejectsUnsafeRepositoryUrls(string $url): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Project::register(ProjectId::generate(), OrganizationId::generate(), 'API', $url, new \DateTimeImmutable());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonGitHubRepositoryUrls(): iterable
    {
        yield 'otro proveedor' => ['https://gitlab.com/acme/payments'];
        yield 'dominio parecido' => ['https://github.com.evil.com/acme/payments'];
        yield 'sin repositorio' => ['https://github.com/acme'];
    }

    #[Test]
    #[DataProvider('nonGitHubRepositoryUrls')]
    public function onlyGitHubRepositoriesCanBeRegistered(string $url): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Solo se admiten repositorios de GitHub');

        Project::register(ProjectId::generate(), OrganizationId::generate(), 'API', $url, new \DateTimeImmutable());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidNames(): iterable
    {
        yield 'vacío' => [''];
        yield 'solo espacios' => ['   '];
        yield 'demasiado largo' => [str_repeat('a', 121)];
    }

    #[Test]
    #[DataProvider('invalidNames')]
    public function rejectsInvalidNames(string $name): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Project::register(ProjectId::generate(), OrganizationId::generate(), $name, 'https://github.com/acme/payments.git', new \DateTimeImmutable());
    }
}
