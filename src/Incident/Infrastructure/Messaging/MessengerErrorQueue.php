<?php

declare(strict_types=1);

namespace App\Incident\Infrastructure\Messaging;

use App\Incident\Domain\ErrorNotQueued;
use App\Incident\Domain\ErrorQueue;
use App\Incident\Domain\ErrorReport;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class MessengerErrorQueue implements ErrorQueue
{
    public function __construct(
        private MessageBusInterface $bus,
        private LoggerInterface $logger,
    ) {
    }

    public function enqueue(OrganizationId $organizationId, ProjectId $projectId, ErrorReport $report): void
    {
        try {
            $this->bus->dispatch(new RecordErrorMessage(
                $organizationId->value,
                $projectId->value,
                $report->eventId->value,
                $report->level->value,
                $report->exceptionClass,
                $report->message,
                $report->file,
                $report->line,
                $report->trace,
                $report->environment,
                $report->occurredAt->format(\DATE_ATOM),
            ));
        } catch (TransportException $failure) {
            $this->logger->error('No se pudo encolar un error recibido.', [
                'projectId' => $projectId->value,
                'exception' => $failure,
            ]);

            throw ErrorNotQueued::create($failure);
        }
    }
}
