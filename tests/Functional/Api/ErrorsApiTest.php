<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Incident\Domain\Incident;
use App\Incident\Domain\IngestKey;
use App\Incident\Domain\IngestKeyId;
use App\Incident\Domain\IngestKeySecret;
use App\Incident\Infrastructure\Messaging\RecordErrorMessage;
use App\Incident\Infrastructure\Messaging\RecordErrorMessageHandler;
use App\Incident\Infrastructure\Persistence\Doctrine\DoctrineIngestKeyRepository;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectId;
use App\Project\Infrastructure\Persistence\Doctrine\DoctrineProjectRepository;
use App\Tests\Support\WebIntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class ErrorsApiTest extends WebIntegrationTestCase
{
    private const ERROR = [
        'level' => 'critical',
        'class' => 'App\OrderNotFound',
        'message' => 'Pedido 42 no encontrado',
        'file' => 'src/Order.php',
        'line' => 12,
        'trace' => "#0 src/Order.php(12): App\\Order->find('hunter2')\n#1 {main}",
        'environment' => 'prod',
    ];

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();

        $limiter = self::getContainer()->get('cache.ingest_limiter');
        self::assertInstanceOf(CacheItemPoolInterface::class, $limiter);
        $limiter->clear();

        $organizationId = OrganizationId::generate();
        $project = Project::register(ProjectId::generate(), $organizationId, 'billing-api', 'https://github.com/acme/billing-api', new \DateTimeImmutable());
        (new DoctrineProjectRepository($this->entityManager))->save($project);
        $secret = IngestKeySecret::generate();
        (new DoctrineIngestKeyRepository($this->entityManager))
            ->save(IngestKey::issue(IngestKeyId::generate(), $organizationId, $project->id(), $secret, new \DateTimeImmutable()));
        $this->secret = $secret->reveal();
    }

    #[Test]
    public function anErrorSentWithAKeyEndsUpAsAnIncident(): void
    {
        $this->send(self::ERROR);

        self::assertResponseStatusCodeSame(202);
        self::assertArrayHasKey('eventId', $this->jsonResponse());
        // No abre sesión: es una API para máquinas.
        self::assertFalse($this->client->getResponse()->headers->has('Set-Cookie'));

        $message = $this->onlyQueuedMessage();
        self::assertStringNotContainsString('hunter2', $message->trace);
        $worker = self::getContainer()->get(RecordErrorMessageHandler::class);
        self::assertInstanceOf(RecordErrorMessageHandler::class, $worker);
        $worker($message);

        $incidents = $this->entityManager->getRepository(Incident::class)->findAll();
        self::assertCount(1, $incidents);
        self::assertSame('App\OrderNotFound', $incidents[0]->exceptionClass());
        self::assertSame('critical', $incidents[0]->severity()->value);
        self::assertSame(1, $incidents[0]->occurrences());
    }

    #[Test]
    public function withoutAValidKeyItIsA401(): void
    {
        foreach ([null, 'Bearer inventada', 'Bearer '.IngestKeySecret::generate()->reveal(), 'Basic abc'] as $authorization) {
            $this->send(self::ERROR, $authorization, false);

            self::assertResponseStatusCodeSame(401);
            self::assertResponseHeaderSame('content-type', 'application/json');
            $this->assertNothingWasQueued();
        }
    }

    #[Test]
    public function anIncompleteOrOversizedErrorIsRejected(): void
    {
        foreach ([
            [422, ['message' => 'Sin clase']],
            [422, ['line' => 'doce'] + self::ERROR],
            [413, ['trace' => str_repeat('x', 70_000)] + self::ERROR],
        ] as [$status, $body]) {
            $this->send($body);

            self::assertResponseStatusCodeSame($status);
            $this->assertNothingWasQueued();
        }
    }

    #[Test]
    public function overTheLimitItIsA429ThatSaysWhenToRetry(): void
    {
        // En pruebas el límite es de 3 por minuto.
        for ($i = 0; $i < 3; ++$i) {
            $this->send(self::ERROR);
            self::assertResponseStatusCodeSame(202);
        }

        $this->send(self::ERROR);

        self::assertResponseStatusCodeSame(429);
        self::assertGreaterThan(0, (int) $this->client->getResponse()->headers->get('Retry-After'));
        $this->assertNothingWasQueued();
    }

    /**
     * @param array<string, mixed> $body
     */
    private function send(array $body, ?string $authorization = null, bool $withKey = true): void
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        $authorization = $withKey ? 'Bearer '.$this->secret : $authorization;
        if (null !== $authorization) {
            $server['HTTP_AUTHORIZATION'] = $authorization;
        }

        $this->client->request('POST', '/api/errors', server: $server, content: json_encode($body, \JSON_THROW_ON_ERROR));
    }

    /** El transporte en memoria se vacía en cada petición: solo habla de la última. */
    private function assertNothingWasQueued(): void
    {
        self::assertSame([], $this->transport()->getSent());
    }

    private function onlyQueuedMessage(): RecordErrorMessage
    {
        $sent = array_values($this->transport()->getSent());
        self::assertCount(1, $sent);
        $message = $sent[0]->getMessage();
        self::assertInstanceOf(RecordErrorMessage::class, $message);

        return $message;
    }

    private function transport(): InMemoryTransport
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return $transport;
    }
}
