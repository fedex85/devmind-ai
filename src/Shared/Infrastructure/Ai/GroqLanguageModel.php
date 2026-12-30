<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Ai;

use App\Shared\Domain\LanguageModel;
use App\Shared\Domain\LanguageModelUnavailable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Modelo abierto servido por Groq (API compatible con la de OpenAI).
 */
final readonly class GroqLanguageModel implements LanguageModel
{
    private const URL = 'https://api.groq.com/openai/v1/chat/completions';

    /** Junto con la petición (un archivo de 12.000 bytes) debe caber en el límite de tokens por minuto del plan gratuito. */
    private const MAX_OUTPUT_TOKENS = 2500;

    public function __construct(
        private HttpClientInterface $http,
        #[Autowire(env: 'GROQ_API_KEY')]
        #[\SensitiveParameter]
        private string $apiKey,
        #[Autowire(env: 'GROQ_MODEL')]
        private string $model,
    ) {
    }

    public function name(): string
    {
        return $this->model;
    }

    public function ask(string $system, string $user, string $schemaName, array $schema): string
    {
        if ('' === $this->apiKey) {
            throw LanguageModelUnavailable::notConfigured();
        }

        try {
            $response = $this->http->request('POST', self::URL, [
                'headers' => ['Authorization' => 'Bearer '.$this->apiKey],
                'json' => [
                    'model' => $this->model,
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => $user],
                    ],
                    'reasoning_effort' => 'low',
                    'include_reasoning' => false,
                    'temperature' => 0.2,
                    'max_completion_tokens' => self::MAX_OUTPUT_TOKENS,
                    'response_format' => [
                        'type' => 'json_schema',
                        'json_schema' => ['name' => $schemaName, 'strict' => true, 'schema' => $schema],
                    ],
                ],
                'timeout' => 30,
                'max_duration' => 60,
            ]);

            $status = $response->getStatusCode();

            if (429 === $status) {
                $retryAfter = $response->getHeaders(false)['retry-after'][0] ?? null;

                throw LanguageModelUnavailable::rateLimited(is_numeric($retryAfter) ? (int) ceil((float) $retryAfter) : null);
            }

            if (413 === $status) {
                throw LanguageModelUnavailable::tooLarge();
            }

            if (200 !== $status) {
                throw LanguageModelUnavailable::create();
            }

            $data = $response->toArray(false);
        } catch (ExceptionInterface) {
            // No se encadena el fallo original: podría llevar la URL o las cabeceras.
            throw LanguageModelUnavailable::create();
        }

        $choices = $data['choices'] ?? null;
        $choice = \is_array($choices) ? ($choices[0] ?? null) : null;
        $message = \is_array($choice) ? ($choice['message'] ?? null) : null;
        $content = \is_array($message) ? ($message['content'] ?? null) : null;

        // 'length' indica una respuesta cortada: el JSON estaría incompleto.
        if (!\is_array($choice) || 'stop' !== ($choice['finish_reason'] ?? null) || !\is_string($content)) {
            throw LanguageModelUnavailable::invalidAnswer();
        }

        return $content;
    }
}
