<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Ai;

use App\Shared\Domain\LanguageModel;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Elige el proveedor de IA según `AI_PROVIDER` (ADR 0010).
 */
final readonly class LanguageModelFactory
{
    public function __construct(
        private GroqLanguageModel $groq,
        private ClaudeLanguageModel $claude,
        #[Autowire(env: 'AI_PROVIDER')]
        private string $provider,
    ) {
    }

    public function create(): LanguageModel
    {
        return match ($this->provider) {
            'groq' => $this->groq,
            'claude' => $this->claude,
            default => throw new \LogicException('AI_PROVIDER debe ser "groq" o "claude".'),
        };
    }
}
