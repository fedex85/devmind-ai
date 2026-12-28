<?php

declare(strict_types=1);

namespace App\Tests\Integration\Project;

use App\Organization\Domain\OrganizationId;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectAlreadyRegistered;
use App\Project\Domain\ProjectId;
use App\Project\Infrastructure\Persistence\Doctrine\DoctrineProjectRepository;
use App\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class DoctrineProjectRepositoryTest extends IntegrationTestCase
{
    #[Test]
    public function aDuplicatedNameThatSlipsPastTheCheckIsReportedAsAlreadyRegistered(): void
    {
        // Simula dos peticiones simultáneas: la segunda pasa la comprobación previa y choca con el índice único.
        $repository = new DoctrineProjectRepository($this->entityManager);
        $organizationId = OrganizationId::generate();
        $repository->save($this->project($organizationId, 'API de pagos'));

        $this->expectException(ProjectAlreadyRegistered::class);
        $this->expectExceptionMessage('API de pagos');

        $repository->save($this->project($organizationId, 'API de pagos'));
    }

    #[Test]
    public function persistsAndReadsBackAProject(): void
    {
        $repository = new DoctrineProjectRepository($this->entityManager);
        $organizationId = OrganizationId::generate();
        $project = $this->project($organizationId, 'API de pagos');
        $repository->save($project);
        $this->entityManager->clear();

        $found = $repository->ofId($organizationId, $project->id()) ?? self::fail('No se encontró el proyecto.');

        self::assertSame('API de pagos', $found->name());
        self::assertSame('https://github.com/acme/repo.git', $found->repositoryUrl());
        self::assertTrue($found->organizationId()->equals($organizationId));
    }

    #[Test]
    public function aProjectIsNotVisibleFromAnotherOrganization(): void
    {
        $repository = new DoctrineProjectRepository($this->entityManager);
        $acme = OrganizationId::generate();
        $globex = OrganizationId::generate();
        $project = $this->project($acme, 'Secreto de Acme');
        $repository->save($project);
        $this->entityManager->clear();

        self::assertNull($repository->ofId($globex, $project->id()));
        self::assertSame([], $repository->ofOrganization($globex));
        self::assertFalse($repository->existsWithName($globex, 'Secreto de Acme'));
    }

    #[Test]
    public function listsTheProjectsOfAnOrganizationInCreationOrder(): void
    {
        $repository = new DoctrineProjectRepository($this->entityManager);
        $organizationId = OrganizationId::generate();
        $repository->save($this->project($organizationId, 'Segundo', '2026-12-18T11:00:00+00:00'));
        $repository->save($this->project($organizationId, 'Primero', '2026-12-18T10:00:00+00:00'));
        $this->entityManager->clear();

        $names = array_map(static fn (Project $project): string => $project->name(), $repository->ofOrganization($organizationId));

        self::assertSame(['Primero', 'Segundo'], $names);
        self::assertTrue($repository->existsWithName($organizationId, 'Primero'));
    }

    private function project(OrganizationId $organizationId, string $name, string $createdAt = '2026-12-18T10:00:00+00:00'): Project
    {
        return Project::register(ProjectId::generate(), $organizationId, $name, 'https://github.com/acme/repo.git', new \DateTimeImmutable($createdAt));
    }
}
