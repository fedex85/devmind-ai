<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class UuidTest extends TestCase
{
    #[Test]
    public function generatedIdsAreValidUuidV4AndUnique(): void
    {
        $first = OrganizationId::generate();
        $second = OrganizationId::generate();

        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $first->value);
        self::assertFalse($first->equals($second));
    }

    #[Test]
    public function normalizesCaseWhenParsing(): void
    {
        $id = OrganizationId::fromString('3F2504E0-4F89-41D3-9A0C-0305E82C3301');

        self::assertSame('3f2504e0-4f89-41d3-9a0c-0305e82c3301', $id->value);
        self::assertSame('3f2504e0-4f89-41d3-9a0c-0305e82c3301', (string) $id);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidUuids(): iterable
    {
        yield 'vacío' => [''];
        yield 'texto libre' => ['no-es-un-uuid'];
        yield 'demasiado corto' => ['3f2504e0-4f89-41d3-9a0c-0305e82c330'];
        yield 'caracteres no hexadecimales' => ['zzzzzzzz-4f89-41d3-9a0c-0305e82c3301'];
        yield 'inyección SQL' => ["' OR '1'='1"];
    }

    #[Test]
    #[DataProvider('invalidUuids')]
    public function rejectsInvalidUuids(string $value): void
    {
        $this->expectException(\InvalidArgumentException::class);

        OrganizationId::fromString($value);
    }

    #[Test]
    public function identifiersOfDifferentTypesAreNeverEqual(): void
    {
        $value = '3f2504e0-4f89-41d3-9a0c-0305e82c3301';

        self::assertTrue(OrganizationId::fromString($value)->equals(OrganizationId::fromString($value)));
        self::assertFalse(OrganizationId::fromString($value)->equals(ProjectId::fromString($value)));
    }
}
