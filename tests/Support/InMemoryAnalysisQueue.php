<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Analysis\Domain\AnalysisJob;
use App\Analysis\Domain\AnalysisNotQueued;
use App\Analysis\Domain\AnalysisQueue;

final class InMemoryAnalysisQueue implements AnalysisQueue
{
    /** @var list<array{job: AnalysisJob, delaySeconds: int}> */
    public array $queued = [];

    public ?AnalysisNotQueued $failure = null;

    public function enqueue(AnalysisJob $job, int $delaySeconds = 0): void
    {
        if (null !== $this->failure) {
            throw $this->failure;
        }

        $this->queued[] = ['job' => $job, 'delaySeconds' => $delaySeconds];
    }
}
