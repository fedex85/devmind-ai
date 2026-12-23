<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Persistence\Doctrine;

use App\Organization\Domain\Organization;
use App\Organization\Domain\OrganizationAlreadyExists;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\OrganizationRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineOrganizationRepository implements OrganizationRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * El índice único es la garantía final: si dos peticiones simultáneas pasan la comprobación previa,
     * la segunda se traduce al error del dominio en lugar de terminar en un 500.
     */
    public function save(Organization $organization): void
    {
        try {
            $this->entityManager->persist($organization);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            throw OrganizationAlreadyExists::withSlug($organization->slug());
        }
    }

    public function ofId(OrganizationId $id): ?Organization
    {
        return $this->entityManager->getRepository(Organization::class)->findOneBy(['id' => $id]);
    }

    public function ofIds(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $found = [];
        foreach ($this->entityManager->getRepository(Organization::class)->findBy(['id' => $ids]) as $organization) {
            $found[$organization->id()->value] = $organization;
        }

        return $found;
    }

    public function ofSlug(string $slug): ?Organization
    {
        return $this->entityManager->getRepository(Organization::class)->findOneBy(['slug' => $slug]);
    }
}
