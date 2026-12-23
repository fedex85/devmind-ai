<?php

declare(strict_types=1);

namespace App\Analysis\Application;

use App\Analysis\Domain\FileAnalyses;
use App\Analysis\Domain\FileAnalysis;
use App\Git\Domain\RepositoryNotFound;
use App\Git\Domain\RepositoryRef;
use App\Git\Domain\RepositoryUnavailable;
use App\Git\Domain\SourceFile;
use App\Git\Domain\SourceFileReader;
use App\Git\Domain\UnsupportedRepository;
use App\Identity\Domain\UserId;
use App\Organization\Application\OrganizationAccess;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;
use App\Project\Domain\ProjectId;
use App\Project\Domain\ProjectNotFound;
use App\Project\Domain\ProjectRepository;
use App\Shared\Domain\Clock;

/**
 * Caso de uso (query): archivos PHP del repositorio con su último análisis. Requiere el permiso ViewProjects.
 *
 * Cada lectura consulta GitHub. Si falla, se muestran los análisis guardados con el motivo.
 */
final readonly class GetProjectQualityHandler
{
    public function __construct(
        private OrganizationAccess $access,
        private ProjectRepository $projects,
        private FileAnalyses $analyses,
        private SourceFileReader $reader,
        private Clock $clock,
    ) {
    }

    /**
     * @throws ProjectNotFound si el proyecto no existe en la organización
     */
    public function __invoke(GetProjectQualityQuery $query): ProjectQualityView
    {
        $organizationId = OrganizationId::fromString($query->organizationId);
        $projectId = ProjectId::fromString($query->projectId);

        $this->access->assertCan($organizationId, UserId::fromString($query->actorId), Permission::ViewProjects);

        $project = $this->projects->ofId($organizationId, $projectId) ?? throw ProjectNotFound::create();
        $analyses = $this->analyses->ofProject($organizationId, $projectId);
        $now = $this->clock->now();

        try {
            $files = $this->reader->phpFiles(RepositoryRef::fromUrl($project->repositoryUrl()));
        } catch (RepositoryUnavailable|RepositoryNotFound|UnsupportedRepository $failure) {
            return new ProjectQualityView(
                $project,
                array_map(
                    static fn (FileAnalysis $analysis): QualityFileView => new QualityFileView($analysis->path, $analysis, $analysis->isInProgress($now), false),
                    $analyses,
                ),
                $failure->getMessage(),
            );
        }

        $byPath = [];
        foreach ($analyses as $analysis) {
            $byPath[$analysis->path] = $analysis;
        }

        return new ProjectQualityView(
            $project,
            array_map(
                static function (SourceFile $file) use ($byPath, $now): QualityFileView {
                    $analysis = $byPath[$file->path] ?? null;

                    return new QualityFileView(
                        $file->path,
                        $analysis,
                        $analysis?->isInProgress($now) ?? false,
                        null !== $analysis?->report && $analysis->sha !== $file->sha,
                    );
                },
                $files,
            ),
            null,
        );
    }
}
