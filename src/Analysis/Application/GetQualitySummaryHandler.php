<?php

declare(strict_types=1);

namespace App\Analysis\Application;

use App\Analysis\Domain\FileAnalyses;
use App\Analysis\Domain\Severity;
use App\Identity\Domain\UserId;
use App\Organization\Application\OrganizationAccess;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;

/**
 * Caso de uso (query): resumen de la calidad del código de la organización. Requiere ViewProjects.
 *
 * Un análisis fallido o pendiente que conserva su último informe sigue contando: es el que también
 * muestra la página del informe.
 */
final readonly class GetQualitySummaryHandler
{
    public function __construct(
        private OrganizationAccess $access,
        private FileAnalyses $analyses,
    ) {
    }

    public function __invoke(GetQualitySummaryQuery $query): QualitySummary
    {
        $organizationId = OrganizationId::fromString($query->organizationId);
        $this->access->assertCan($organizationId, UserId::fromString($query->actorId), Permission::ViewProjects);

        $files = 0;
        $total = 0;
        $high = 0;
        $projects = [];

        foreach ($this->analyses->ofOrganization($organizationId) as $analysis) {
            if (null === $analysis->report) {
                continue;
            }

            ++$files;
            $total += $analysis->report->score;
            $projects[$analysis->projectId->value] = $analysis->projectId->value;

            foreach ($analysis->report->findings as $finding) {
                if (Severity::High === $finding->severity) {
                    ++$high;
                }
            }
        }

        return new QualitySummary($files, $files > 0 ? (int) round($total / $files) : null, $high, array_values($projects));
    }
}
