<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Domain;

use App\Organization\Domain\Organization;
use App\Organization\Domain\OrganizationId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class OrganizationTest extends TestCase
{
    #[Test]
    public function createsAnOrganizationWithTrimmedName(): void
    {
        $id = OrganizationId::generate();
        $createdAt = new \DateTimeImmutable('2026-12-18T10:00:00+00:00');

        $organization = Organization::create($id, '  Acme Corp  ', 'acme-corp', $createdAt);

        self::assertTrue($organization->id()->equals($id));
        self::assertSame('Acme Corp', $organization->name());
        self::assertSame('acme-corp', $organization->slug());
        self::assertSame($createdAt, $organization->createdAt());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidSlugs(): iterable
    {
        yield 'vacío' => [''];
        yield 'demasiado corto' => ['ab'];
        yield 'mayúsculas' => ['Acme'];
        yield 'espacios' => ['acme corp'];
        yield 'empieza con guion' => ['-acme'];
        yield 'termina con guion' => ['acme-'];
        yield 'guiones dobles' => ['acme--corp'];
        yield 'caracteres especiales' => ['acme_corp!'];
        yield 'demasiado largo' => [str_repeat('a', 64)];
    }

    #[Test]
    #[DataProvider('invalidSlugs')]
    public function rejectsInvalidSlugs(string $slug): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Organization::create(OrganizationId::generate(), 'Acme', $slug, new \DateTimeImmutable());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidNames(): iterable
    {
        yield 'vacío' => [''];
        yield 'solo espacios' => ['   '];
        yield 'demasiado largo' => [str_repeat('a', 121)];
    }

    #[Test]
    #[DataProvider('invalidNames')]
    public function rejectsInvalidNames(string $name): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Organization::create(OrganizationId::generate(), $name, 'acme', new \DateTimeImmutable());
    }
}
