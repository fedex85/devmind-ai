<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure;

use App\Shared\Infrastructure\Ai\ClaudeLanguageModel;
use App\Shared\Infrastructure\Ai\GroqLanguageModel;
use App\Shared\Infrastructure\Ai\LanguageModelFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;

final class LanguageModelFactoryTest extends TestCase
{
    #[Test]
    public function theProviderIsChosenByConfiguration(): void
    {
        self::assertSame('modelo-groq', $this->factory('groq')->create()->name());
        self::assertSame('modelo-claude', $this->factory('claude')->create()->name());
    }

    #[Test]
    public function anUnknownProviderIsAConfigurationError(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('AI_PROVIDER');

        $this->factory('otro')->create();
    }

    private function factory(string $provider): LanguageModelFactory
    {
        $http = new MockHttpClient([]);

        return new LanguageModelFactory(
            new GroqLanguageModel($http, '', 'modelo-groq'),
            new ClaudeLanguageModel($http, '', 'modelo-claude'),
            $provider,
        );
    }
}
