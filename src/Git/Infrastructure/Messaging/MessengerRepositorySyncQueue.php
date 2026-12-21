<?php

declare(strict_types=1);

namespace App\Git\Infrastructure\Messaging;

use App\Git\Domain\RepositorySyncQueue;
use App\Identity\Domain\UserId;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class MessengerRepositorySyncQueue implements RepositorySyncQueue
{
    public function __construct(private MessageBusInterface $bus)
    {
    }

    public function enqueue(OrganizationId $organizationId, ProjectId $projectId, UserId $requestedBy): void
    {
        $this->bus->dispatch(new SyncRepositoryMessage($organizationId->value, $projectId->value, $requestedBy->value));
    }
}
