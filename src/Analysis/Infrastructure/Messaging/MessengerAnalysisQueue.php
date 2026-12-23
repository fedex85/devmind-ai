<?php

declare(strict_types=1);

namespace App\Analysis\Infrastructure\Messaging;

use App\Analysis\Domain\AnalysisJob;
use App\Analysis\Domain\AnalysisNotQueued;
use App\Analysis\Domain\AnalysisQueue;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

final readonly class MessengerAnalysisQueue implements AnalysisQueue
{
    public function __construct(
        private MessageBusInterface $bus,
        private LoggerInterface $logger,
    ) {
    }

    public function enqueue(AnalysisJob $job, int $delaySeconds = 0): void
    {
        try {
            $this->bus->dispatch(
                new AnalyzeFileMessage($job->organizationId->value, $job->projectId->value, $job->path, $job->requestedBy->value, $job->attempt),
                $delaySeconds > 0 ? [new DelayStamp($delaySeconds * 1000)] : [],
            );
        } catch (TransportException $failure) {
            $this->logger->error('No se pudo encolar el análisis.', [
                'projectId' => $job->projectId->value,
                'exception' => $failure,
            ]);

            throw AnalysisNotQueued::create($failure);
        }
    }
}
