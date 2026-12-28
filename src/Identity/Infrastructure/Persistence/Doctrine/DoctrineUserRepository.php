<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine;

use App\Identity\Domain\User;
use App\Identity\Domain\UserAlreadyRegistered;
use App\Identity\Domain\UserId;
use App\Identity\Domain\UserRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineUserRepository implements UserRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * El índice único es la garantía final: si dos peticiones simultáneas pasan la comprobación previa,
     * la segunda se traduce al error del dominio en lugar de terminar en un 500.
     */
    public function save(User $user): void
    {
        try {
            $this->entityManager->persist($user);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            throw UserAlreadyRegistered::withEmail($user->email());
        }
    }

    public function ofId(UserId $id): ?User
    {
        return $this->entityManager->getRepository(User::class)->findOneBy(['id' => $id]);
    }

    public function ofIds(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $found = [];
        foreach ($this->entityManager->getRepository(User::class)->findBy(['id' => $ids]) as $user) {
            $found[$user->id()->value] = $user;
        }

        return $found;
    }

    public function ofEmail(string $email): ?User
    {
        return $this->entityManager->getRepository(User::class)->findOneBy(['email' => $email]);
    }
}
