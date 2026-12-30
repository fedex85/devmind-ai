<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Shared\Domain\LanguageModel;
use App\Shared\Infrastructure\Ai\GroqLanguageModel;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class LanguageModelProviderTest extends KernelTestCase
{
    #[Test]
    public function groqIsTheDefaultProvider(): void
    {
        self::assertInstanceOf(GroqLanguageModel::class, self::getContainer()->get(LanguageModel::class));
    }
}
