<?php

declare(strict_types=1);

namespace App\Tests\Unit\Analysis\Infrastructure;

use App\Analysis\Infrastructure\AnalysisPrompt;
use App\Analysis\Infrastructure\AnalysisReportParser;
use App\Analysis\Infrastructure\Claude\ClaudeCodeAnalyzer;
use App\Analysis\Infrastructure\CodeAnalyzerFactory;
use App\Analysis\Infrastructure\Groq\GroqCodeAnalyzer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;

final class CodeAnalyzerFactoryTest extends TestCase
{
    #[Test]
    public function theProviderIsChosenByConfiguration(): void
    {
        self::assertSame('modelo-groq', $this->factory('groq')->create()->model());
        self::assertSame('modelo-claude', $this->factory('claude')->create()->model());
    }

    #[Test]
    public function anUnknownProviderIsAConfigurationError(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('AI_PROVIDER');

        $this->factory('otro')->create();
    }

    private function factory(string $provider): CodeAnalyzerFactory
    {
        $http = new MockHttpClient([]);

        return new CodeAnalyzerFactory(
            new GroqCodeAnalyzer($http, new AnalysisPrompt(), new AnalysisReportParser(), '', 'modelo-groq'),
            new ClaudeCodeAnalyzer($http, new AnalysisPrompt(), new AnalysisReportParser(), '', 'modelo-claude'),
            $provider,
        );
    }
}
