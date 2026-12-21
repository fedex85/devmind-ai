<?php

declare(strict_types=1);

namespace App\Git\Infrastructure\Messaging;

use App\Git\Application\SyncRepositoryCommand;
use App\Git\Application\SyncRepositoryHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Adaptador entre Messenger y el caso de uso: la lógica vive en Application, aquí solo se traduce el mensaje.
 */
#[AsMessageHandler]
final readonly class SyncRepositoryMessageHandler
{
    public function __construct(private SyncRepositoryHandler $handler)
    {
    }

    public function __invoke(SyncRepositoryMessage $message): void
    {
        ($this->handler)(new SyncRepositoryCommand($message->organizationId, $message->projectId, $message->requestedBy));
    }
}
