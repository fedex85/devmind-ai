<?php

declare(strict_types=1);

namespace App\Incident\Infrastructure\Persistence\Doctrine;

use App\Incident\Domain\IngestKey;
use App\Incident\Domain\IngestKeyRepository;
use App\Incident\Domain\IngestKeySecret;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineIngestKeyRepository implements IngestKeyRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function save(IngestKey $key): void
    {
        $this->entityManager->persist($key);
        $this->entityManager->flush();
    }

    public function remove(IngestKey $key): void
    {
        $this->entityManager->remove($key);
        $this->entityManager->flush();
    }

    public function ofProject(OrganizationId $organizationId, ProjectId $projectId): ?IngestKey
    {
        return $this->entityManager->getRepository(IngestKey::class)->findOneBy([
            'organizationId' => $organizationId,
            'projectId' => $projectId,
        ]);
    }

    public function ofSecret(IngestKeySecret $secret): ?IngestKey
    {
        return $this->entityManager->getRepository(IngestKey::class)->findOneBy(['hash' => $secret->hash()]);
    }
}
