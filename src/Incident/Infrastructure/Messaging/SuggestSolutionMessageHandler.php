<?php

declare(strict_types=1);

namespace App\Incident\Infrastructure\Messaging;

use App\Incident\Application\RunSuggestionCommand;
use App\Incident\Application\RunSuggestionHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SuggestSolutionMessageHandler
{
    public function __construct(private RunSuggestionHandler $handler)
    {
    }

    public function __invoke(SuggestSolutionMessage $message): void
    {
        ($this->handler)(new RunSuggestionCommand($message->organizationId, $message->incidentId, $message->attempt));
    }
}
