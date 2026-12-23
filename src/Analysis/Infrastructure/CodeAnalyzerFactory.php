<?php

declare(strict_types=1);

namespace App\Analysis\Infrastructure;

use App\Analysis\Domain\CodeAnalyzer;
use App\Analysis\Infrastructure\Claude\ClaudeCodeAnalyzer;
use App\Analysis\Infrastructure\Groq\GroqCodeAnalyzer;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Elige el proveedor de IA según `AI_PROVIDER` (ADR 0010).
 */
final readonly class CodeAnalyzerFactory
{
    public function __construct(
        private GroqCodeAnalyzer $groq,
        private ClaudeCodeAnalyzer $claude,
        #[Autowire(env: 'AI_PROVIDER')]
        private string $provider,
    ) {
    }

    public function create(): CodeAnalyzer
    {
        return match ($this->provider) {
            'groq' => $this->groq,
            'claude' => $this->claude,
            default => throw new \LogicException('AI_PROVIDER debe ser "groq" o "claude".'),
        };
    }
}
