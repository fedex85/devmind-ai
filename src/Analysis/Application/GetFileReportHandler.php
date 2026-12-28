<?php

declare(strict_types=1);

namespace App\Analysis\Application;

use App\Analysis\Domain\FileAnalyses;
use App\Git\Domain\SourceFileNotFound;
use App\Identity\Domain\UserId;
use App\Organization\Application\OrganizationAccess;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;
use App\Project\Domain\ProjectId;
use App\Project\Domain\ProjectNotFound;
use App\Project\Domain\ProjectRepository;
use App\Shared\Domain\Clock;

/**
 * Caso de uso (query): último análisis de un archivo. Requiere el permiso ViewProjects.
 *
 * No consulta GitHub: recargar el informe mientras se espera no gasta su cuota.
 */
final readonly class GetFileReportHandler
{
    public function __construct(
        private OrganizationAccess $access,
        private ProjectRepository $projects,
        private FileAnalyses $analyses,
        private Clock $clock,
    ) {
    }

    /**
     * @throws ProjectNotFound    si el proyecto no existe en la organización
     * @throws SourceFileNotFound si nunca se pidió el análisis de ese archivo
     */
    public function __invoke(GetFileReportQuery $query): FileReportView
    {
        $organizationId = OrganizationId::fromString($query->organizationId);
        $projectId = ProjectId::fromString($query->projectId);

        $this->access->assertCan($organizationId, UserId::fromString($query->actorId), Permission::ViewProjects);

        $project = $this->projects->ofId($organizationId, $projectId) ?? throw ProjectNotFound::create();
        $analysis = $this->analyses->ofPath($organizationId, $projectId, $query->path) ?? throw SourceFileNotFound::create();

        return new FileReportView($project, $analysis, $analysis->isInProgress($this->clock->now()));
    }
}
