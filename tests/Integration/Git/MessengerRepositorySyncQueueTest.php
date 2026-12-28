<?php

declare(strict_types=1);

namespace App\Tests\Integration\Git;

use App\Git\Infrastructure\Messaging\MessengerRepositorySyncQueue;
use App\Git\Infrastructure\Messaging\SyncRepositoryMessage;
use App\Identity\Domain\UserId;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * Comprueba la configuración real de Messenger: el mensaje se enruta al transporte `async`
 * (en pruebas es en memoria, no hace falta RabbitMQ).
 */
final class MessengerRepositorySyncQueueTest extends KernelTestCase
{
    #[Test]
    public function enqueuingSendsASingleMessageWithOnlyTheIdentifiersToTheAsyncTransport(): void
    {
        self::bootKernel();
        $bus = self::getContainer()->get('messenger.bus.default');
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        $organizationId = OrganizationId::generate();
        $projectId = ProjectId::generate();
        $requestedBy = UserId::generate();

        (new MessengerRepositorySyncQueue($bus, new NullLogger()))->enqueue($organizationId, $projectId, $requestedBy);

        $sent = $transport->getSent();
        self::assertCount(1, $sent);
        $message = $sent[0]->getMessage();
        self::assertInstanceOf(SyncRepositoryMessage::class, $message);
        self::assertSame($organizationId->value, $message->organizationId);
        self::assertSame($projectId->value, $message->projectId);
        self::assertSame($requestedBy->value, $message->requestedBy);
    }
}
