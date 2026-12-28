<?php

declare(strict_types=1);

namespace App\Tests\Integration\Identity;

use App\Identity\Domain\User;
use App\Identity\Domain\UserAlreadyRegistered;
use App\Identity\Domain\UserId;
use App\Identity\Infrastructure\Persistence\Doctrine\DoctrineUserRepository;
use App\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class DoctrineUserRepositoryTest extends IntegrationTestCase
{
    #[Test]
    public function aDuplicatedEmailThatSlipsPastTheCheckIsReportedAsAlreadyRegistered(): void
    {
        $repository = new DoctrineUserRepository($this->entityManager);
        $repository->save(User::register(UserId::generate(), 'ana@example.com', 'hash', new \DateTimeImmutable()));

        $this->expectException(UserAlreadyRegistered::class);
        $this->expectExceptionMessage('ana@example.com');

        $repository->save(User::register(UserId::generate(), 'ana@example.com', 'otro-hash', new \DateTimeImmutable()));
    }

    #[Test]
    public function findsSeveralUsersAtOnceIndexedById(): void
    {
        $repository = new DoctrineUserRepository($this->entityManager);
        $ana = UserId::generate();
        $luis = UserId::generate();
        $repository->save(User::register($ana, 'ana@example.com', 'hash', new \DateTimeImmutable()));
        $repository->save(User::register($luis, 'luis@example.com', 'hash', new \DateTimeImmutable()));
        $repository->save(User::register(UserId::generate(), 'otra@example.com', 'hash', new \DateTimeImmutable()));
        $this->entityManager->clear();

        $found = $repository->ofIds([$ana, $luis, UserId::generate()]);

        self::assertCount(2, $found);
        self::assertSame('ana@example.com', $found[$ana->value]->email());
        self::assertSame('luis@example.com', $found[$luis->value]->email());
        self::assertSame([], $repository->ofIds([]));
    }

    #[Test]
    public function persistsAndReadsBackAUser(): void
    {
        $repository = new DoctrineUserRepository($this->entityManager);
        $id = UserId::generate();
        $repository->save(User::register($id, 'ana@example.com', 'hash-de-prueba', new \DateTimeImmutable('2026-12-18T10:00:00+00:00')));
        $this->entityManager->clear();

        $byId = $repository->ofId($id) ?? self::fail('No se encontró por id.');
        $byEmail = $repository->ofEmail('ana@example.com') ?? self::fail('No se encontró por email.');

        self::assertSame('ana@example.com', $byId->email());
        self::assertSame('hash-de-prueba', $byId->passwordHash());
        self::assertTrue($byEmail->id()->equals($id));
    }

    #[Test]
    public function returnsNullWhenTheUserDoesNotExist(): void
    {
        $repository = new DoctrineUserRepository($this->entityManager);

        self::assertNull($repository->ofId(UserId::generate()));
        self::assertNull($repository->ofEmail('nadie@example.com'));
    }
}
