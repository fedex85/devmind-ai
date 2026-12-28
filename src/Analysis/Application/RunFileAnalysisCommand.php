<?php

declare(strict_types=1);

namespace App\Analysis\Application;

final readonly class RunFileAnalysisCommand
{
    public function __construct(
        public string $organizationId,
        public string $projectId,
        public string $path,
        public string $requestedBy,
        public int $attempt,
    ) {
    }
}
