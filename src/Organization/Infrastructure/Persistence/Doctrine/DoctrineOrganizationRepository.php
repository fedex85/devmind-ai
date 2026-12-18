<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Persistence\Doctrine;

use App\Organization\Domain\Organization;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\OrganizationRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineOrganizationRepository implements OrganizationRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function save(Organization $organization): void
    {
        $this->entityManager->persist($organization);
        $this->entityManager->flush();
    }

    public function ofId(OrganizationId $id): ?Organization
    {
        return $this->entityManager->getRepository(Organization::class)->findOneBy(['id' => $id]);
    }

    public function ofSlug(string $slug): ?Organization
    {
        return $this->entityManager->getRepository(Organization::class)->findOneBy(['slug' => $slug]);
    }
}
