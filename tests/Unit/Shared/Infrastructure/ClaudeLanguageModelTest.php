<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure;

use App\Shared\Domain\LanguageModelUnavailable;
use App\Shared\Infrastructure\Ai\ClaudeLanguageModel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Todo con HTTP simulado: este adaptador no se ha ejecutado contra la API real de Claude (ADR 0010).
 */
final class ClaudeLanguageModelTest extends TestCase
{
    private const SCHEMA = ['type' => 'object', 'properties' => ['cause' => ['type' => 'string']], 'required' => ['cause'], 'additionalProperties' => false];
    private const ANSWER = '{"cause":"Falta validar."}';

    #[Test]
    public function asksClaudeForAJsonAnswer(): void
    {
        $response = self::message(self::ANSWER);

        $this->model($response)->ask('Instrucciones', 'Texto', 'respuesta', self::SCHEMA);

        self::assertSame('POST', $response->getRequestMethod());
        self::assertSame('https://api.anthropic.com/v1/messages', $response->getRequestUrl());

        $options = $response->getRequestOptions();
        self::assertSame(['x-api-key: clave-de-prueba'], $options['normalized_headers']['x-api-key']);
        self::assertSame(['anthropic-version: 2026-10-21'], $options['normalized_headers']['anthropic-version']);

        self::assertIsString($options['body']);
        $body = json_decode($options['body'], true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('claude-haiku-5-5', $body['model']);
        self::assertSame(8000, $body['max_tokens']);
        self::assertSame('json_schema', $body['output_config']['format']['type']);
        self::assertSame(self::SCHEMA, $body['output_config']['format']['schema']);
        self::assertSame('Instrucciones', $body['system']);
        self::assertSame('user', $body['messages'][0]['role']);
        self::assertSame('Texto', $body['messages'][0]['content']);
        // Esta versión de la API responde 400 si se envía.
        self::assertArrayNotHasKey('temperature', $body);
    }

    #[Test]
    public function returnsTheAnswerIgnoringTheThinkingBlock(): void
    {
        self::assertSame(self::ANSWER, $this->model(self::message(self::ANSWER))->ask('Instrucciones', 'Texto', 'respuesta', self::SCHEMA));
    }

    #[Test]
    #[DataProvider('unusableAnswers')]
    public function anUnusableAnswerIsRejected(MockResponse $response): void
    {
        $this->expectException(LanguageModelUnavailable::class);

        $this->model($response)->ask('Instrucciones', 'Texto', 'respuesta', self::SCHEMA);
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function unusableAnswers(): iterable
    {
        yield 'cortada por longitud' => [self::message(self::ANSWER, 'max_tokens')];
        yield 'rechazada por el modelo' => [self::message(self::ANSWER, 'refusal')];
        yield 'no cumple el esquema' => [self::message(self::ANSWER, 'schema_enforcement_failed')];
        yield 'sin contenido' => [new MockResponse('{"stop_reason":"end_turn","content":[]}', ['response_headers' => ['content-type: application/json']])];
        yield 'clave rechazada' => [new MockResponse('{}', ['http_code' => 401])];
        yield 'saturada' => [new MockResponse('{}', ['http_code' => 529])];
        yield 'transporte caído' => [new MockResponse('', ['error' => 'host unreachable'])];
    }

    #[Test]
    public function theRateLimitSaysWhenToRetryButTheSpendLimitDoesNot(): void
    {
        self::assertSame(12, $this->rateLimited(['retry-after: 12'])->retryAfterSeconds);
        // Sin cabecera (por ejemplo, tope de gasto agotado) no se reintenta solo.
        self::assertNull($this->rateLimited([])->retryAfterSeconds);
    }

    #[Test]
    public function theErrorMessageDoesNotLeakTheKeyOrTheResponse(): void
    {
        try {
            $this->model(new MockResponse('{"error":"detalle interno"}', ['http_code' => 500]))->ask('Instrucciones', 'Texto', 'respuesta', self::SCHEMA);
            self::fail('Debía fallar.');
        } catch (LanguageModelUnavailable $e) {
            self::assertStringNotContainsString('clave-de-prueba', $e->getMessage());
            self::assertStringNotContainsString('detalle interno', $e->getMessage());
        }
    }

    #[Test]
    public function withoutAKeyNothingIsSent(): void
    {
        $http = new MockHttpClient([]);
        $model = new ClaudeLanguageModel($http, '', 'claude-haiku-5-5');

        try {
            $model->ask('Instrucciones', 'Texto', 'respuesta', self::SCHEMA);
            self::fail('Debía fallar.');
        } catch (LanguageModelUnavailable $e) {
            self::assertSame(LanguageModelUnavailable::notConfigured()->getMessage(), $e->getMessage());
            self::assertSame(0, $http->getRequestsCount());
        }
    }

    private function model(MockResponse $response): ClaudeLanguageModel
    {
        return new ClaudeLanguageModel(new MockHttpClient($response), 'clave-de-prueba', 'claude-haiku-5-5');
    }

    /**
     * @param list<string> $headers
     */
    private function rateLimited(array $headers): LanguageModelUnavailable
    {
        try {
            $this->model(new MockResponse('{}', ['http_code' => 429, 'response_headers' => $headers]))->ask('Instrucciones', 'Texto', 'respuesta', self::SCHEMA);
        } catch (LanguageModelUnavailable $e) {
            return $e;
        }

        self::fail('Debía fallar.');
    }

    private static function message(string $content, string $stopReason = 'end_turn'): MockResponse
    {
        return new MockResponse(
            json_encode([
                'type' => 'message',
                'role' => 'assistant',
                'stop_reason' => $stopReason,
                'content' => [
                    ['type' => 'thinking', 'thinking' => '', 'signature' => 'firma'],
                    ['type' => 'text', 'text' => $content],
                ],
            ], \JSON_THROW_ON_ERROR),
            ['response_headers' => ['content-type: application/json']],
        );
    }
}
