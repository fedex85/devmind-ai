<?php

declare(strict_types=1);

namespace App\Tests\Unit\Incident\Domain;

use App\Incident\Domain\Fingerprint;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FingerprintTest extends TestCase
{
    #[Test]
    #[DataProvider('sameError')]
    public function theSameErrorWithOtherIdentifiersHasTheSameFingerprint(string $first, string $second): void
    {
        self::assertSame(
            Fingerprint::of('App\E', $first, 'src/A.php')->value,
            Fingerprint::of('App\E', $second, 'src/A.php')->value,
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function sameError(): iterable
    {
        yield 'números' => ['Pedido 42 no encontrado', 'Pedido 1337 no encontrado'];
        yield 'uuid' => ['Usuario 8c17f003-875b-4550-bd09-2cd264443cfb', 'Usuario e6f61d58-b716-4c6e-a367-0979b5113ce5'];
        yield 'hexadecimal' => ['Commit a1b2c3d4e5f6', 'Commit 9f8e7d6c5b4a'];
        yield 'espacios' => ['Pedido  no encontrado', "Pedido no encontrado\n"];
    }

    #[Test]
    public function anotherClassFileOrMessageIsAnotherError(): void
    {
        $values = [
            Fingerprint::of('App\E', 'Falta "name"', 'src/A.php')->value,
            Fingerprint::of('App\F', 'Falta "name"', 'src/A.php')->value,
            Fingerprint::of('App\E', 'Falta "name"', 'src/B.php')->value,
            Fingerprint::of('App\E', 'Falta "email"', 'src/A.php')->value,
            Fingerprint::of('App\E', 'Falta "name"', null)->value,
        ];

        self::assertCount(5, array_unique($values));
        self::assertSame(64, \strlen($values[0]));
    }
}
