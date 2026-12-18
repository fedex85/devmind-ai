<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Infrastructure;

use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Identity\Infrastructure\Security\SecurityUser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SecurityUserTest extends TestCase
{
    private const HASH = '$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ012345';

    #[Test]
    public function isBuiltFromTheDomainUserAndExposesTheEmailAsIdentifier(): void
    {
        $id = UserId::generate();
        $domainUser = User::register($id, 'ana@example.com', self::HASH, new \DateTimeImmutable());

        $user = SecurityUser::fromDomain($domainUser);

        self::assertTrue($user->id()->equals($id));
        self::assertSame('ana@example.com', $user->getUserIdentifier());
        self::assertSame(self::HASH, $user->getPassword());
    }

    #[Test]
    public function everyAuthenticatedUserOnlyHasTheBaseRole(): void
    {
        $user = new SecurityUser(UserId::generate(), 'ana@example.com', self::HASH);

        // Los roles de negocio son por organización (Membership), no globales.
        self::assertSame(['ROLE_USER'], $user->getRoles());
    }

    #[Test]
    public function theSessionNeverStoresThePasswordHash(): void
    {
        $id = UserId::generate();
        $user = new SecurityUser($id, 'ana@example.com', self::HASH);

        $serialized = serialize($user);
        $restored = unserialize($serialized);

        self::assertStringNotContainsString(self::HASH, $serialized);
        self::assertInstanceOf(SecurityUser::class, $restored);
        self::assertTrue($restored->id()->equals($id));
        self::assertSame('ana@example.com', $restored->getUserIdentifier());
    }
}
