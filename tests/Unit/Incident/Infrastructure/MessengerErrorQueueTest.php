<?php

declare(strict_types=1);

namespace App\Tests\Unit\Incident\Infrastructure;

use App\Incident\Domain\ErrorNotQueued;
use App\Incident\Infrastructure\Messaging\MessengerErrorQueue;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use App\Tests\Support\ErrorReports;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;

final class MessengerErrorQueueTest extends TestCase
{
    #[Test]
    public function aBrokerFailureBecomesADomainErrorWithoutDetails(): void
    {
        $bus = self::createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willThrowException(new TransportException('amqp://usuario:secreto@host'));

        try {
            (new MessengerErrorQueue($bus, new NullLogger()))->enqueue(OrganizationId::generate(), ProjectId::generate(), ErrorReports::at('2026-12-28T10:00:00+00:00'));
            self::fail('Debía fallar.');
        } catch (ErrorNotQueued $e) {
            self::assertStringNotContainsString('secreto', $e->getMessage());
        }
    }
}
