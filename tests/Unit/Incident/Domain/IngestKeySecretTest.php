<?php

declare(strict_types=1);

namespace App\Tests\Unit\Incident\Domain;

use App\Incident\Domain\IngestKeySecret;
use App\Incident\Domain\InvalidIngestKey;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class IngestKeySecretTest extends TestCase
{
    #[Test]
    public function eachSecretIsDifferentAndCanBeReadBack(): void
    {
        $secret = IngestKeySecret::generate();

        self::assertMatchesRegularExpression('/^dmk_[0-9a-f]{64}$/', $secret->reveal());
        self::assertNotSame($secret->reveal(), IngestKeySecret::generate()->reveal());
        self::assertSame($secret->hash(), IngestKeySecret::fromString($secret->reveal())->hash());
        self::assertStringNotContainsString($secret->hash(), $secret->reveal());
        self::assertSame(substr($secret->reveal(), -4), $secret->hint());
    }

    #[Test]
    #[DataProvider('malformed')]
    public function aMalformedKeyIsRejected(string $value): void
    {
        $this->expectException(InvalidIngestKey::class);

        IngestKeySecret::fromString($value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformed(): iterable
    {
        yield 'vacía' => [''];
        yield 'sin prefijo' => [str_repeat('a', 64)];
        yield 'corta' => ['dmk_abc'];
        yield 'con salto de línea' => ['dmk_'.str_repeat('a', 64)."\n"];
    }
}
