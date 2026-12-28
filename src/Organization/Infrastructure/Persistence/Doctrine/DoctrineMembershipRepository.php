<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Persistence\Doctrine;

use App\Identity\Domain\UserId;
use App\Organization\Domain\AlreadyMember;
use App\Organization\Domain\Membership;
use App\Organization\Domain\MembershipRepository;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineMembershipRepository implements MembershipRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * El índice único es la garantía final: si dos peticiones simultáneas pasan la comprobación previa,
     * la segunda se traduce al error del dominio en lugar de terminar en un 500.
     */
    public function save(Membership $membership): void
    {
        try {
            $this->entityManager->persist($membership);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            throw AlreadyMember::create();
        }
    }

    public function remove(Membership $membership): void
    {
        $this->entityManager->remove($membership);
        $this->entityManager->flush();
    }

    public function ofUser(OrganizationId $organizationId, UserId $userId): ?Membership
    {
        return $this->entityManager->getRepository(Membership::class)->findOneBy([
            'organizationId' => $organizationId,
            'userId' => $userId,
        ]);
    }

    public function ofOrganization(OrganizationId $organizationId): array
    {
        return $this->entityManager->getRepository(Membership::class)->findBy(
            ['organizationId' => $organizationId],
            ['joinedAt' => 'ASC'],
        );
    }

    public function forUser(UserId $userId): array
    {
        return $this->entityManager->getRepository(Membership::class)->findBy(
            ['userId' => $userId],
            ['joinedAt' => 'ASC'],
        );
    }

    public function countAdmins(OrganizationId $organizationId): int
    {
        return $this->entityManager->getRepository(Membership::class)->count([
            'organizationId' => $organizationId,
            'role' => Role::Admin,
        ]);
    }
}
