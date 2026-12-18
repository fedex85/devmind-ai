<?php

declare(strict_types=1);

namespace App\Project\Infrastructure\Persistence\Doctrine;

use App\Organization\Domain\OrganizationId;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectId;
use App\Project\Domain\ProjectRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineProjectRepository implements ProjectRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function save(Project $project): void
    {
        $this->entityManager->persist($project);
        $this->entityManager->flush();
    }

    public function ofId(OrganizationId $organizationId, ProjectId $id): ?Project
    {
        // La organización forma parte SIEMPRE del criterio: aislamiento entre tenants.
        return $this->entityManager->getRepository(Project::class)->findOneBy([
            'organizationId' => $organizationId,
            'id' => $id,
        ]);
    }

    public function ofOrganization(OrganizationId $organizationId): array
    {
        return $this->entityManager->getRepository(Project::class)->findBy(
            ['organizationId' => $organizationId],
            ['createdAt' => 'ASC'],
        );
    }

    public function existsWithName(OrganizationId $organizationId, string $name): bool
    {
        return null !== $this->entityManager->getRepository(Project::class)->findOneBy([
            'organizationId' => $organizationId,
            'name' => $name,
        ]);
    }
}
