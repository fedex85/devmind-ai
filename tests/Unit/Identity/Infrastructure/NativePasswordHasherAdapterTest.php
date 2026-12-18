<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Infrastructure;

use App\Identity\Infrastructure\Security\NativePasswordHasherAdapter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class NativePasswordHasherAdapterTest extends TestCase
{
    #[Test]
    public function hashesWithASaltAndVerifiesTheOriginalPassword(): void
    {
        $hasher = new NativePasswordHasherAdapter();

        $first = $hasher->hash('una contraseña larga y segura');
        $second = $hasher->hash('una contraseña larga y segura');

        self::assertNotSame('una contraseña larga y segura', $first);
        self::assertNotSame($first, $second, 'Cada hash debe llevar su propia sal.');
        self::assertTrue($hasher->verify($first, 'una contraseña larga y segura'));
        self::assertFalse($hasher->verify($first, 'otra contraseña distinta'));
    }
}
