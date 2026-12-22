<?php

declare(strict_types=1);

namespace App\Git\Infrastructure\Messaging;

use App\Git\Domain\RepositorySyncNotQueued;
use App\Git\Domain\RepositorySyncQueue;
use App\Identity\Domain\UserId;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class MessengerRepositorySyncQueue implements RepositorySyncQueue
{
    public function __construct(
        private MessageBusInterface $bus,
        private LoggerInterface $logger,
    ) {
    }

    public function enqueue(OrganizationId $organizationId, ProjectId $projectId, UserId $requestedBy): void
    {
        try {
            $this->bus->dispatch(new SyncRepositoryMessage($organizationId->value, $projectId->value, $requestedBy->value));
        } catch (TransportException $failure) {
            $this->logger->error('No se pudo encolar la sincronización del repositorio.', [
                'projectId' => $projectId->value,
                'exception' => $failure,
            ]);

            throw RepositorySyncNotQueued::create($failure);
        }
    }
}
