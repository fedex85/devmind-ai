<?php

declare(strict_types=1);

namespace App\Tests\Unit\Incident\Application;

use App\Incident\Application\ReceiveErrorCommand;
use App\Incident\Application\ReceiveErrorHandler;
use App\Incident\Domain\EventId;
use App\Incident\Domain\IngestKey;
use App\Incident\Domain\IngestKeyId;
use App\Incident\Domain\IngestKeySecret;
use App\Incident\Domain\IngestLimitExceeded;
use App\Incident\Domain\InvalidIngestKey;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use App\Tests\Support\FakeIngestLimiter;
use App\Tests\Support\FixedClock;
use App\Tests\Support\InMemoryErrorQueue;
use App\Tests\Support\InMemoryIngestKeyRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ReceiveErrorHandlerTest extends TestCase
{
    private FakeIngestLimiter $limiter;
    private InMemoryErrorQueue $queue;
    private ReceiveErrorHandler $handler;
    private IngestKeySecret $secret;
    private OrganizationId $organizationId;
    private ProjectId $projectId;

    protected function setUp(): void
    {
        $keys = new InMemoryIngestKeyRepository();
        $this->limiter = new FakeIngestLimiter();
        $this->queue = new InMemoryErrorQueue();
        // FixedClock: 2026-12-18T10:00:00+00:00.
        $this->handler = new ReceiveErrorHandler($keys, $this->limiter, $this->queue, new FixedClock());
        $this->secret = IngestKeySecret::generate();
        $this->organizationId = OrganizationId::generate();
        $this->projectId = ProjectId::generate();
        $keys->save(IngestKey::issue(IngestKeyId::generate(), $this->organizationId, $this->projectId, $this->secret, new \DateTimeImmutable()));
    }

    #[Test]
    public function queuesTheErrorOfTheProjectOfTheKeyWithoutSensitiveData(): void
    {
        $event = EventId::generate();

        $returned = $this->receive(eventId: $event->value, occurredAt: '2026-12-18T10:30:00+01:00', message: 'password=hunter2');

        self::assertSame($event->value, $returned);
        self::assertCount(1, $this->queue->queued);
        $queued = $this->queue->queued[0];
        self::assertTrue($queued['organizationId']->equals($this->organizationId));
        self::assertTrue($queued['projectId']->equals($this->projectId));
        self::assertStringNotContainsString('hunter2', $queued['report']->message);
        self::assertSame('2026-12-18T09:30:00+00:00', $queued['report']->occurredAt->format('c'));
    }

    #[Test]
    public function theIdentifierAndTheMomentAreOptional(): void
    {
        $returned = $this->receive();

        self::assertSame($returned, $this->queue->queued[0]['report']->eventId->value);
        self::assertSame('2026-12-18T10:00:00+00:00', $this->queue->queued[0]['report']->occurredAt->format('c'));
    }

    #[Test]
    public function anUnknownKeyIsRejected(): void
    {
        $this->expectException(InvalidIngestKey::class);

        $this->receive(secret: IngestKeySecret::generate()->reveal());
    }

    #[Test]
    public function overTheLimitNothingIsQueued(): void
    {
        $this->limiter->failure = IngestLimitExceeded::retryAfter(30);

        try {
            $this->receive();
            self::fail('Debía rechazarse.');
        } catch (IngestLimitExceeded $e) {
            self::assertSame(30, $e->retryAfterSeconds);
            self::assertSame([], $this->queue->queued);
        }
    }

    #[Test]
    #[DataProvider('unusableMoments')]
    public function aMomentThatIsNotAnIsoDateOrIsTooOldIsRejected(string $occurredAt): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->receive(occurredAt: $occurredAt);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unusableMoments(): iterable
    {
        yield 'texto' => ['ayer'];
        yield 'palabra que PHP entiende' => ['yesterday'];
        yield 'fecha imposible' => ['2026-13-45T10:00:00+00:00'];
        yield 'hace más de 30 días' => ['2026-11-01T10:00:00+00:00'];
    }

    private function receive(?string $secret = null, ?string $eventId = null, ?string $occurredAt = null, string $message = 'Falla'): string
    {
        return ($this->handler)(new ReceiveErrorCommand(
            $secret ?? $this->secret->reveal(),
            $eventId,
            'error',
            'App\E',
            $message,
            'src/A.php',
            3,
            '',
            'prod',
            $occurredAt,
        ));
    }
}
