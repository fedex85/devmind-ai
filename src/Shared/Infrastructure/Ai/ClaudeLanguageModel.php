<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Ai;

use App\Shared\Domain\LanguageModel;
use App\Shared\Domain\LanguageModelUnavailable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * API de Claude. Es el proveedor previsto para un uso real, pero es de pago: por defecto
 * se usa Groq. Solo se ha probado con HTTP simulado, nunca contra la API real (ADR 0010).
 */
final readonly class ClaudeLanguageModel implements LanguageModel
{
    private const URL = 'https://api.anthropic.com/v1/messages';

    /** Con esta versión, enviar `temperature` es un error 400. */
    private const API_VERSION = '2026-10-21';

    /** Incluye los tokens de razonamiento del modelo, no solo los de la respuesta. */
    private const MAX_OUTPUT_TOKENS = 8000;

    public function __construct(
        private HttpClientInterface $http,
        #[Autowire(env: 'CLAUDE_API_KEY')]
        #[\SensitiveParameter]
        private string $apiKey,
        #[Autowire(env: 'CLAUDE_MODEL')]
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
                'headers' => ['x-api-key' => $this->apiKey, 'anthropic-version' => self::API_VERSION],
                'json' => [
                    'model' => $this->model,
                    'max_tokens' => self::MAX_OUTPUT_TOKENS,
                    'system' => $system,
                    'messages' => [['role' => 'user', 'content' => $user]],
                    'output_config' => [
                        'format' => ['type' => 'json_schema', 'schema' => $schema],
                    ],
                ],
                'timeout' => 90,
                'max_duration' => 120,
            ]);

            $status = $response->getStatusCode();

            if (429 === $status) {
                // Sin `retry-after` (por ejemplo, tope de gasto agotado) la petición no se reintenta sola.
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

        // Cualquier otro motivo (max_tokens, refusal...) puede traer un JSON incompleto o fuera del esquema.
        if ('end_turn' !== ($data['stop_reason'] ?? null)) {
            throw LanguageModelUnavailable::invalidAnswer();
        }

        return self::text($data['content'] ?? null);
    }

    /**
     * La respuesta es una lista de bloques: el de razonamiento va antes que el de texto.
     */
    private static function text(mixed $content): string
    {
        foreach (\is_array($content) ? $content : [] as $block) {
            if (\is_array($block) && 'text' === ($block['type'] ?? null) && \is_string($block['text'] ?? null)) {
                return $block['text'];
            }
        }

        throw LanguageModelUnavailable::invalidAnswer();
    }
}
