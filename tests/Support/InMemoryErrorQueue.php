<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Incident\Domain\ErrorQueue;
use App\Incident\Domain\ErrorReport;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;

final class InMemoryErrorQueue implements ErrorQueue
{
    /** @var list<array{organizationId: OrganizationId, projectId: ProjectId, report: ErrorReport}> */
    public array $queued = [];

    public function enqueue(OrganizationId $organizationId, ProjectId $projectId, ErrorReport $report): void
    {
        $this->queued[] = ['organizationId' => $organizationId, 'projectId' => $projectId, 'report' => $report];
    }
}
