<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Incident\Domain\IncidentId;
use App\Incident\Domain\SolutionSuggestion;
use App\Incident\Domain\SolutionSuggestions;
use App\Organization\Domain\OrganizationId;

final class InMemorySolutionSuggestions implements SolutionSuggestions
{
    /** @var array<string, SolutionSuggestion> */
    private array $suggestions = [];

    public function save(SolutionSuggestion $suggestion): void
    {
        $this->suggestions[$suggestion->organizationId->value.'|'.$suggestion->incidentId->value] = $suggestion;
    }

    public function ofIncident(OrganizationId $organizationId, IncidentId $incidentId): ?SolutionSuggestion
    {
        return $this->suggestions[$organizationId->value.'|'.$incidentId->value] ?? null;
    }
}
