<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Domain\LanguageModel;

final class FakeLanguageModel implements LanguageModel
{
    /** @var array{system: string, user: string, schemaName: string, schema: array<string, mixed>}|null */
    public ?array $asked = null;

    public function __construct(private readonly string $answer)
    {
    }

    /**
     * @param array<string, mixed> $answer
     */
    public static function answering(array $answer): self
    {
        return new self(json_encode($answer, \JSON_THROW_ON_ERROR));
    }

    public function name(): string
    {
        return 'modelo-de-prueba';
    }

    public function ask(string $system, string $user, string $schemaName, array $schema): string
    {
        $this->asked = ['system' => $system, 'user' => $user, 'schemaName' => $schemaName, 'schema' => $schema];

        return $this->answer;
    }
}
