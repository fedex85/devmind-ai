<?php

declare(strict_types=1);

namespace App\Analysis\Domain;

use App\Identity\Domain\UserId;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;

/**
 * Trabajo de análisis pendiente de ejecutar.
 */
final readonly class AnalysisJob
{
    public function __construct(
        public OrganizationId $organizationId,
        public ProjectId $projectId,
        public string $path,
        public UserId $requestedBy,
        public int $attempt = 1,
    ) {
    }
}
