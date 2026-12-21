<?php

declare(strict_types=1);

namespace App\Tests\Integration\Organization;

use App\Organization\Domain\Organization;
use App\Organization\Domain\OrganizationAlreadyExists;
use App\Organization\Domain\OrganizationId;
use App\Organization\Infrastructure\Persistence\Doctrine\DoctrineOrganizationRepository;
use App\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class DoctrineOrganizationRepositoryTest extends IntegrationTestCase
{
    #[Test]
    public function aDuplicatedSlugThatSlipsPastTheCheckIsReportedAsAlreadyExisting(): void
    {
        $repository = new DoctrineOrganizationRepository($this->entityManager);
        $repository->save(Organization::create(OrganizationId::generate(), 'Acme', 'acme', new \DateTimeImmutable()));

        $this->expectException(OrganizationAlreadyExists::class);
        $this->expectExceptionMessage('acme');

        $repository->save(Organization::create(OrganizationId::generate(), 'Otra Acme', 'acme', new \DateTimeImmutable()));
    }

    #[Test]
    public function persistsAndReadsBackAnOrganization(): void
    {
        $repository = new DoctrineOrganizationRepository($this->entityManager);
        $id = OrganizationId::generate();
        $repository->save(Organization::create($id, 'Acme Corp', 'acme-corp', new \DateTimeImmutable('2026-12-18T10:00:00+00:00')));
        $this->entityManager->clear();

        $byId = $repository->ofId($id) ?? self::fail('No se encontró por id.');
        $bySlug = $repository->ofSlug('acme-corp') ?? self::fail('No se encontró por slug.');

        self::assertSame('Acme Corp', $byId->name());
        self::assertTrue($bySlug->id()->equals($id));
        self::assertSame('2026-12-18 10:00:00', $byId->createdAt()->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function returnsNullWhenTheOrganizationDoesNotExist(): void
    {
        $repository = new DoctrineOrganizationRepository($this->entityManager);

        self::assertNull($repository->ofId(OrganizationId::generate()));
        self::assertNull($repository->ofSlug('no-existe'));
    }
}
