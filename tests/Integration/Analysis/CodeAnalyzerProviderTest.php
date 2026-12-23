<?php

declare(strict_types=1);

namespace App\Tests\Integration\Analysis;

use App\Analysis\Domain\CodeAnalyzer;
use App\Analysis\Infrastructure\Groq\GroqCodeAnalyzer;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class CodeAnalyzerProviderTest extends KernelTestCase
{
    #[Test]
    public function groqIsTheDefaultProvider(): void
    {
        self::assertInstanceOf(GroqCodeAnalyzer::class, self::getContainer()->get(CodeAnalyzer::class));
    }
}
