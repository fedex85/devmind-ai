<?php

declare(strict_types=1);

namespace App\Tests\Unit\Git\Infrastructure;

use App\Git\Domain\RepositorySyncNotQueued;
use App\Git\Infrastructure\Messaging\MessengerRepositorySyncQueue;
use App\Identity\Domain\UserId;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;

final class MessengerRepositorySyncQueueTest extends TestCase
{
    #[Test]
    public function aBrokerFailureBecomesADomainErrorAndIsLogged(): void
    {
        $brokerFailure = new TransportException('Could not connect to the AMQP server.');
        $bus = new class($brokerFailure) implements MessageBusInterface {
            public function __construct(private readonly TransportException $failure)
            {
            }

            public function dispatch(object $message, array $stamps = []): Envelope
            {
                throw $this->failure;
            }
        };
        $logger = new class extends AbstractLogger {
            /** @var list<mixed> */
            public array $levels = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->levels[] = $level;
            }
        };
        $queue = new MessengerRepositorySyncQueue($bus, $logger);

        try {
            $queue->enqueue(OrganizationId::generate(), ProjectId::generate(), UserId::generate());
            self::fail('Debe avisar de que no se pudo encolar.');
        } catch (RepositorySyncNotQueued $error) {
            self::assertSame($brokerFailure, $error->getPrevious());
            self::assertSame(['error'], $logger->levels);
        }
    }
}
