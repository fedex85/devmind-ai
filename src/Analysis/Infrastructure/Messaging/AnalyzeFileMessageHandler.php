<?php

declare(strict_types=1);

namespace App\Analysis\Infrastructure\Messaging;

use App\Analysis\Application\RunFileAnalysisCommand;
use App\Analysis\Application\RunFileAnalysisHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class AnalyzeFileMessageHandler
{
    public function __construct(private RunFileAnalysisHandler $handler)
    {
    }

    public function __invoke(AnalyzeFileMessage $message): void
    {
        ($this->handler)(new RunFileAnalysisCommand(
            $message->organizationId,
            $message->projectId,
            $message->path,
            $message->requestedBy,
            $message->attempt,
        ));
    }
}
