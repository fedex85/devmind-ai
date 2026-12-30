<?php

declare(strict_types=1);

namespace App\Incident\Infrastructure\Messaging;

use App\Incident\Domain\IncidentId;
use App\Incident\Domain\SuggestionNotQueued;
use App\Incident\Domain\SuggestionQueue;
use App\Organization\Domain\OrganizationId;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

final readonly class MessengerSuggestionQueue implements SuggestionQueue
{
    public function __construct(
        private MessageBusInterface $bus,
        private LoggerInterface $logger,
    ) {
    }

    public function enqueue(OrganizationId $organizationId, IncidentId $incidentId, int $attempt = 1, int $delaySeconds = 0): void
    {
        try {
            $this->bus->dispatch(
                new SuggestSolutionMessage($organizationId->value, $incidentId->value, $attempt),
                $delaySeconds > 0 ? [new DelayStamp($delaySeconds * 1000)] : [],
            );
        } catch (TransportException $failure) {
            $this->logger->error('No se pudo encolar la sugerencia.', [
                'incidentId' => $incidentId->value,
                'exception' => $failure,
            ]);

            throw SuggestionNotQueued::create($failure);
        }
    }
}
