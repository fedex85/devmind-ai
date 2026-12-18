<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Domain;

use App\Identity\Domain\PasswordPolicy;
use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    #[Test]
    public function registersAUserWithANormalizedEmail(): void
    {
        $id = UserId::generate();
        $createdAt = new \DateTimeImmutable('2026-12-18T10:00:00+00:00');

        $user = User::register($id, '  Ana.Lopez@Example.COM ', 'hash', $createdAt);

        self::assertTrue($user->id()->equals($id));
        self::assertSame('ana.lopez@example.com', $user->email());
        self::assertSame('hash', $user->passwordHash());
        self::assertSame($createdAt, $user->createdAt());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidEmails(): iterable
    {
        yield 'vacío' => [''];
        yield 'sin arroba' => ['ana.example.com'];
        yield 'sin dominio' => ['ana@'];
        yield 'con espacios' => ['ana lopez@example.com'];
        yield 'demasiado largo' => [str_repeat('a', 250).'@example.com'];
    }

    #[Test]
    #[DataProvider('invalidEmails')]
    public function rejectsInvalidEmails(string $email): void
    {
        $this->expectException(\InvalidArgumentException::class);

        User::register(UserId::generate(), $email, 'hash', new \DateTimeImmutable());
    }

    #[Test]
    public function passwordPolicyAcceptsAStrongEnoughPassword(): void
    {
        PasswordPolicy::assertAcceptable('una contraseña larga y segura');

        $this->expectNotToPerformAssertions();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function weakPasswords(): iterable
    {
        yield 'vacía' => [''];
        yield 'solo espacios' => ['                '];
        yield 'demasiado corta' => ['corta123'];
        yield 'justo bajo el mínimo' => [str_repeat('a', 11)];
        yield 'demasiado larga' => [str_repeat('a', 129)];
    }

    #[Test]
    #[DataProvider('weakPasswords')]
    public function passwordPolicyRejectsWeakPasswords(string $password): void
    {
        $this->expectException(\InvalidArgumentException::class);

        PasswordPolicy::assertAcceptable($password);
    }
}
