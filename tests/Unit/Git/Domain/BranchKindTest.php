<?php

declare(strict_types=1);

namespace App\Tests\Unit\Git\Domain;

use App\Git\Domain\BranchKind;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BranchKindTest extends TestCase
{
    /**
     * @return iterable<string, array{string, BranchKind}>
     */
    public static function branches(): iterable
    {
        yield 'main' => ['main', BranchKind::Main];
        yield 'master' => ['master', BranchKind::Main];
        yield 'develop' => ['develop', BranchKind::Develop];
        yield 'feature' => ['feature/login', BranchKind::Feature];
        yield 'feature anidada' => ['feature/auth/oauth', BranchKind::Feature];
        yield 'release' => ['release/1.2.0', BranchKind::Release];
        yield 'hotfix' => ['hotfix/urgente', BranchKind::Hotfix];

        yield 'prefijo sin barra' => ['featurex', BranchKind::Other];
        yield 'solo el prefijo' => ['feature', BranchKind::Other];
        yield 'prefijo con barra y nada más' => ['feature/', BranchKind::Other];
        yield 'rama de un bot' => ['dependabot/npm/lodash', BranchKind::Other];
        yield 'las mayúsculas no cuentan' => ['Feature/Login', BranchKind::Other];
        yield 'main con sufijo' => ['main-old', BranchKind::Other];
        yield 'vacía' => ['', BranchKind::Other];
    }

    #[Test]
    #[DataProvider('branches')]
    public function classifiesBranchesFollowingGitFlow(string $name, BranchKind $expected): void
    {
        self::assertSame($expected, BranchKind::classify($name));
    }

    #[Test]
    public function theStoredValuesAreStable(): void
    {
        // Se guardan en MongoDB: cambiar un valor dejaría datos antiguos sin interpretar.
        self::assertSame(
            ['main', 'develop', 'feature', 'release', 'hotfix', 'other'],
            array_map(static fn (BranchKind $kind): string => $kind->value, BranchKind::cases()),
        );
    }
}
