<?php

declare(strict_types=1);

namespace App\Tests\Unit\Health\Infrastructure;

use App\Health\Domain\Status;
use App\Health\Infrastructure\Probe\PhpRuntimeProbe;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PhpRuntimeProbeTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, Status}>
     */
    public static function versions(): iterable
    {
        yield 'misma versión' => ['8.4.0', '8.4.0', Status::Up];
        yield 'versión superior' => ['8.4.0', '8.4.7', Status::Up];
        yield 'versión inferior' => ['8.4.0', '8.3.15', Status::Down];
    }

    #[Test]
    #[DataProvider('versions')]
    public function comparesTheRuntimeAgainstTheMinimumVersion(string $minimum, string $current, Status $expected): void
    {
        $result = (new PhpRuntimeProbe($minimum, $current))->check();

        self::assertSame($expected, $result->status);
        self::assertSame('php', $result->name);
    }

    #[Test]
    public function doesNotDiscloseVersionNumbers(): void
    {
        $result = (new PhpRuntimeProbe('8.4.0', '8.3.15'))->check();

        self::assertStringNotContainsString('8.3.15', $result->detail);
        self::assertStringNotContainsString('8.4.0', $result->detail);
    }
}
