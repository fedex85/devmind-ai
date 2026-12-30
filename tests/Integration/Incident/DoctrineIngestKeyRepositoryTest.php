<?php

declare(strict_types=1);

namespace App\Tests\Integration\Incident;

use App\Incident\Domain\IngestKey;
use App\Incident\Domain\IngestKeyId;
use App\Incident\Domain\IngestKeySecret;
use App\Incident\Infrastructure\Persistence\Doctrine\DoctrineIngestKeyRepository;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use App\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class DoctrineIngestKeyRepositoryTest extends IntegrationTestCase
{
    #[Test]
    public function aKeyIsFoundByItsSecretAndByItsProjectUntilItIsRemoved(): void
    {
        $repository = new DoctrineIngestKeyRepository($this->entityManager);
        $organizationId = OrganizationId::generate();
        $projectId = ProjectId::generate();
        $secret = IngestKeySecret::generate();
        $repository->save(IngestKey::issue(IngestKeyId::generate(), $organizationId, $projectId, $secret, new \DateTimeImmutable()));
        $this->entityManager->clear();

        $found = $repository->ofSecret($secret) ?? self::fail('No se encontró.');
        self::assertTrue($found->projectId()->equals($projectId));
        self::assertNull($repository->ofSecret(IngestKeySecret::generate()));
        self::assertNotNull($repository->ofProject($organizationId, $projectId));
        self::assertNull($repository->ofProject(OrganizationId::generate(), $projectId));

        $repository->remove($found);
        $this->entityManager->clear();

        self::assertNull($repository->ofSecret($secret));
    }

    #[Test]
    public function theSecretIsNotStored(): void
    {
        $secret = IngestKeySecret::generate();
        (new DoctrineIngestKeyRepository($this->entityManager))
            ->save(IngestKey::issue(IngestKeyId::generate(), OrganizationId::generate(), ProjectId::generate(), $secret, new \DateTimeImmutable()));

        $row = $this->entityManager->getConnection()->fetchAssociative('SELECT * FROM ingest_keys');

        self::assertIsArray($row);
        self::assertNotContains($secret->reveal(), $row);
        self::assertContains($secret->hash(), $row);
    }
}
