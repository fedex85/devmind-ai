<?php

declare(strict_types=1);

namespace App\Incident\Infrastructure\Messaging;

use App\Incident\Application\RecordErrorCommand;
use App\Incident\Application\RecordErrorHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class RecordErrorMessageHandler
{
    public function __construct(private RecordErrorHandler $handler)
    {
    }

    public function __invoke(RecordErrorMessage $message): void
    {
        ($this->handler)(new RecordErrorCommand(
            $message->organizationId,
            $message->projectId,
            $message->eventId,
            $message->level,
            $message->exceptionClass,
            $message->message,
            $message->file,
            $message->line,
            $message->trace,
            $message->environment,
            $message->occurredAt,
        ));
    }
}
