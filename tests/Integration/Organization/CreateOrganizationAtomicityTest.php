<?php

declare(strict_types=1);

namespace App\Tests\Integration\Organization;

use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Identity\Infrastructure\Persistence\Doctrine\DoctrineUserRepository;
use App\Organization\Application\CreateOrganizationCommand;
use App\Organization\Application\CreateOrganizationHandler;
use App\Organization\Domain\Membership;
use App\Organization\Domain\MembershipRepository;
use App\Organization\Domain\OrganizationId;
use App\Organization\Infrastructure\Persistence\Doctrine\DoctrineOrganizationRepository;
use App\Shared\Infrastructure\Persistence\Doctrine\DoctrineTransactionManager;
use App\Tests\Support\FixedClock;
use App\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Con PostgreSQL real: si guardar al primer administrador falla, la organización tampoco queda guardada.
 */
final class CreateOrganizationAtomicityTest extends IntegrationTestCase
{
    #[Test]
    public function aFailureSavingTheAdministratorLeavesNoOrganizationBehind(): void
    {
        $owner = UserId::generate();
        (new DoctrineUserRepository($this->entityManager))->save(User::register($owner, 'ana@example.com', 'hash', new \DateTimeImmutable()));

        $handler = new CreateOrganizationHandler(
            new DoctrineOrganizationRepository($this->entityManager),
            new DoctrineUserRepository($this->entityManager),
            new FailingMembershipRepository(),
            new FixedClock(),
            new DoctrineTransactionManager($this->entityManager),
        );

        try {
            $handler(new CreateOrganizationCommand($owner->value, 'Acme', 'acme'));
            self::fail('Se esperaba el fallo al guardar la pertenencia.');
        } catch (\RuntimeException $failure) {
            self::assertSame('Fallo simulado al guardar la pertenencia.', $failure->getMessage());
        }

        $organizations = $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM organizations');
        self::assertSame(0, (int) $organizations);
    }
}

/**
 * Repositorio de pertenencias que falla al guardar, para provocar el error a mitad de la transacción.
 */
final class FailingMembershipRepository implements MembershipRepository
{
    public function save(Membership $membership): void
    {
        throw new \RuntimeException('Fallo simulado al guardar la pertenencia.');
    }

    public function remove(Membership $membership): void
    {
    }

    public function ofUser(OrganizationId $organizationId, UserId $userId): ?Membership
    {
        return null;
    }

    public function ofOrganization(OrganizationId $organizationId): array
    {
        return [];
    }

    public function countAdmins(OrganizationId $organizationId): int
    {
        return 0;
    }

    public function forUser(UserId $userId): array
    {
        return [];
    }
}
