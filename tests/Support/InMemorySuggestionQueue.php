<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Incident\Domain\IncidentId;
use App\Incident\Domain\SuggestionNotQueued;
use App\Incident\Domain\SuggestionQueue;
use App\Organization\Domain\OrganizationId;

final class InMemorySuggestionQueue implements SuggestionQueue
{
    /** @var list<array{incidentId: string, attempt: int, delaySeconds: int}> */
    public array $queued = [];

    public ?SuggestionNotQueued $failure = null;

    public function enqueue(OrganizationId $organizationId, IncidentId $incidentId, int $attempt = 1, int $delaySeconds = 0): void
    {
        if (null !== $this->failure) {
            throw $this->failure;
        }

        $this->queued[] = ['incidentId' => $incidentId->value, 'attempt' => $attempt, 'delaySeconds' => $delaySeconds];
    }
}
