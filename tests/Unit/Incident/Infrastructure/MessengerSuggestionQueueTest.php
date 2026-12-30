<?php

declare(strict_types=1);

namespace App\Tests\Unit\Incident\Infrastructure;

use App\Incident\Domain\IncidentId;
use App\Incident\Domain\SuggestionNotQueued;
use App\Incident\Infrastructure\Messaging\MessengerSuggestionQueue;
use App\Incident\Infrastructure\Messaging\SuggestSolutionMessage;
use App\Organization\Domain\OrganizationId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

final class MessengerSuggestionQueueTest extends TestCase
{
    #[Test]
    public function dispatchesOnlyIdentifiersWithTheDelayInMilliseconds(): void
    {
        $incidentId = IncidentId::generate();
        $sent = null;
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')->willReturnCallback(static function (object $message, array $stamps) use (&$sent): Envelope {
            $sent = new Envelope($message, $stamps);

            return $sent;
        });

        (new MessengerSuggestionQueue($bus, new NullLogger()))->enqueue(OrganizationId::generate(), $incidentId, 2, 20);

        self::assertInstanceOf(Envelope::class, $sent);
        $message = $sent->getMessage();
        self::assertInstanceOf(SuggestSolutionMessage::class, $message);
        self::assertSame($incidentId->value, $message->incidentId);
        self::assertSame(2, $message->attempt);
        self::assertSame(20000, $sent->last(DelayStamp::class)?->getDelay());
    }

    #[Test]
    public function aBrokerFailureBecomesADomainError(): void
    {
        $bus = self::createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willThrowException(new TransportException('amqp://usuario:secreto@host'));
        $this->expectException(SuggestionNotQueued::class);

        (new MessengerSuggestionQueue($bus, new NullLogger()))->enqueue(OrganizationId::generate(), IncidentId::generate());
    }
}
