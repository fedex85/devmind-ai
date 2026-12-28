<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Incident\Domain\ErrorOccurrences;
use App\Incident\Domain\ErrorReport;
use App\Incident\Domain\Fingerprint;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;

final class InMemoryErrorOccurrences implements ErrorOccurrences
{
    /** @var array<string, array<string, ErrorReport>> */
    private array $reports = [];

    public function save(OrganizationId $organizationId, ProjectId $projectId, Fingerprint $fingerprint, ErrorReport $report): void
    {
        $this->reports[self::key($organizationId, $projectId, $fingerprint)][$report->eventId->value] = $report;
    }

    public function count(OrganizationId $organizationId, ProjectId $projectId, Fingerprint $fingerprint): int
    {
        return \count($this->reports[self::key($organizationId, $projectId, $fingerprint)] ?? []);
    }

    public function latest(OrganizationId $organizationId, ProjectId $projectId, Fingerprint $fingerprint, int $limit): array
    {
        $reports = array_values($this->reports[self::key($organizationId, $projectId, $fingerprint)] ?? []);
        usort($reports, static fn (ErrorReport $a, ErrorReport $b): int => $b->occurredAt <=> $a->occurredAt);

        return \array_slice($reports, 0, max(0, $limit));
    }

    private static function key(OrganizationId $organizationId, ProjectId $projectId, Fingerprint $fingerprint): string
    {
        return $organizationId->value.'|'.$projectId->value.'|'.$fingerprint->value;
    }
}
