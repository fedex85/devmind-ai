<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure;

use App\Shared\Domain\LanguageModelUnavailable;
use App\Shared\Infrastructure\Ai\GroqLanguageModel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GroqLanguageModelTest extends TestCase
{
    private const SCHEMA = ['type' => 'object', 'properties' => ['cause' => ['type' => 'string']], 'required' => ['cause'], 'additionalProperties' => false];
    private const ANSWER = '{"cause":"Falta validar."}';

    #[Test]
    public function asksGroqForAStrictJsonAnswer(): void
    {
        $response = self::completion(self::ANSWER);

        $this->model($response)->ask('Instrucciones', 'Texto', 'respuesta', self::SCHEMA);

        self::assertSame('POST', $response->getRequestMethod());
        self::assertSame('https://api.groq.com/openai/v1/chat/completions', $response->getRequestUrl());

        $options = $response->getRequestOptions();
        self::assertSame(['Authorization: Bearer clave-de-prueba'], $options['normalized_headers']['authorization']);

        self::assertIsString($options['body']);
        $body = json_decode($options['body'], true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('openai/gpt-oss-120b', $body['model']);
        self::assertSame('low', $body['reasoning_effort']);
        self::assertFalse($body['include_reasoning']);
        self::assertSame(2500, $body['max_completion_tokens']);
        self::assertSame('json_schema', $body['response_format']['type']);
        self::assertTrue($body['response_format']['json_schema']['strict']);
        self::assertSame('system', $body['messages'][0]['role']);
        self::assertSame('Instrucciones', $body['messages'][0]['content']);
        self::assertSame('Texto', $body['messages'][1]['content']);
        self::assertSame('respuesta', $body['response_format']['json_schema']['name']);
        self::assertSame(self::SCHEMA, $body['response_format']['json_schema']['schema']);
    }

    #[Test]
    public function returnsTheAnswerAsIs(): void
    {
        self::assertSame(self::ANSWER, $this->model(self::completion(self::ANSWER))->ask('Instrucciones', 'Texto', 'respuesta', self::SCHEMA));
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
        yield 'cortada por longitud' => [self::completion(self::ANSWER, 'length')];
        yield 'sin opciones' => [new MockResponse('{"choices":[]}', ['response_headers' => ['content-type: application/json']])];
        yield 'error del servidor' => [new MockResponse('{}', ['http_code' => 500])];
        yield 'clave rechazada' => [new MockResponse('{}', ['http_code' => 401])];
        yield 'transporte caído' => [new MockResponse('', ['error' => 'host unreachable'])];
    }

    #[Test]
    public function theRateLimitSaysWhenToRetry(): void
    {
        $response = new MockResponse('{}', ['http_code' => 429, 'response_headers' => ['retry-after: 12']]);

        try {
            $this->model($response)->ask('Instrucciones', 'Texto', 'respuesta', self::SCHEMA);
            self::fail('Debía fallar.');
        } catch (LanguageModelUnavailable $e) {
            self::assertSame(12, $e->retryAfterSeconds);
        }
    }

    #[Test]
    public function theErrorMessageDoesNotLeakTheKeyOrTheResponse(): void
    {
        $response = new MockResponse('{"error":"detalle interno"}', ['http_code' => 500]);

        try {
            $this->model($response)->ask('Instrucciones', 'Texto', 'respuesta', self::SCHEMA);
            self::fail('Debía fallar.');
        } catch (LanguageModelUnavailable $e) {
            self::assertStringNotContainsString('clave-de-prueba', $e->getMessage());
            self::assertStringNotContainsString('detalle interno', $e->getMessage());
        }
    }

    #[Test]
    public function withoutAKeyNothingIsSent(): void
    {
        // MockHttpClient sin respuestas falla si se hace cualquier petición.
        $model = new GroqLanguageModel(new MockHttpClient([]), '', 'openai/gpt-oss-120b');

        $this->expectException(LanguageModelUnavailable::class);

        $model->ask('Instrucciones', 'Texto', 'respuesta', self::SCHEMA);
    }

    private function model(MockResponse $response): GroqLanguageModel
    {
        return new GroqLanguageModel(new MockHttpClient($response), 'clave-de-prueba', 'openai/gpt-oss-120b');
    }

    private static function completion(string $content, string $finishReason = 'stop'): MockResponse
    {
        return new MockResponse(
            json_encode(['choices' => [['finish_reason' => $finishReason, 'message' => ['content' => $content]]]], \JSON_THROW_ON_ERROR),
            ['response_headers' => ['content-type: application/json']],
        );
    }
}
