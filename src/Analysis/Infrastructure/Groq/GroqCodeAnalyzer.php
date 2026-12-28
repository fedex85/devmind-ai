<?php

declare(strict_types=1);

namespace App\Analysis\Infrastructure\Groq;

use App\Analysis\Domain\AnalysisReport;
use App\Analysis\Domain\AnalysisUnavailable;
use App\Analysis\Domain\CodeAnalyzer;
use App\Analysis\Infrastructure\AnalysisPrompt;
use App\Analysis\Infrastructure\AnalysisReportParser;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Análisis con un modelo abierto servido por Groq (API compatible con la de OpenAI).
 */
final readonly class GroqCodeAnalyzer implements CodeAnalyzer
{
    private const URL = 'https://api.groq.com/openai/v1/chat/completions';

    /** Junto con el archivo (12.000 bytes) debe caber en el límite de tokens por minuto del plan gratuito. */
    private const MAX_OUTPUT_TOKENS = 2500;

    public function __construct(
        private HttpClientInterface $http,
        private AnalysisPrompt $prompt,
        private AnalysisReportParser $parser,
        #[Autowire(env: 'GROQ_API_KEY')]
        #[\SensitiveParameter]
        private string $apiKey,
        #[Autowire(env: 'GROQ_MODEL')]
        private string $model,
    ) {
    }

    public function model(): string
    {
        return $this->model;
    }

    public function analyze(string $path, string $code): AnalysisReport
    {
        if ('' === $this->apiKey) {
            throw AnalysisUnavailable::notConfigured();
        }

        try {
            $response = $this->http->request('POST', self::URL, [
                'headers' => ['Authorization' => 'Bearer '.$this->apiKey],
                'json' => [
                    'model' => $this->model,
                    'messages' => [
                        ['role' => 'system', 'content' => $this->prompt->system()],
                        ['role' => 'user', 'content' => $this->prompt->user($path, $code)],
                    ],
                    'reasoning_effort' => 'low',
                    'include_reasoning' => false,
                    'temperature' => 0.2,
                    'max_completion_tokens' => self::MAX_OUTPUT_TOKENS,
                    'response_format' => [
                        'type' => 'json_schema',
                        'json_schema' => ['name' => 'code_analysis', 'strict' => true, 'schema' => $this->prompt->schema()],
                    ],
                ],
                'timeout' => 30,
                'max_duration' => 60,
            ]);

            $status = $response->getStatusCode();

            if (429 === $status) {
                $retryAfter = $response->getHeaders(false)['retry-after'][0] ?? null;

                throw AnalysisUnavailable::rateLimited(is_numeric($retryAfter) ? (int) ceil((float) $retryAfter) : null);
            }

            if (413 === $status) {
                throw AnalysisUnavailable::tooLarge();
            }

            if (200 !== $status) {
                throw AnalysisUnavailable::create();
            }

            $data = $response->toArray(false);
        } catch (ExceptionInterface) {
            // No se encadena el fallo original: podría llevar la URL o las cabeceras.
            throw AnalysisUnavailable::create();
        }

        $choices = $data['choices'] ?? null;
        $choice = \is_array($choices) ? ($choices[0] ?? null) : null;
        $message = \is_array($choice) ? ($choice['message'] ?? null) : null;
        $content = \is_array($message) ? ($message['content'] ?? null) : null;

        // 'length' indica una respuesta cortada: el JSON estaría incompleto.
        if (!\is_array($choice) || 'stop' !== ($choice['finish_reason'] ?? null) || !\is_string($content)) {
            throw AnalysisUnavailable::invalidAnswer();
        }

        return $this->parser->parse($content, \count(AnalysisPrompt::lines($code)));
    }
}
