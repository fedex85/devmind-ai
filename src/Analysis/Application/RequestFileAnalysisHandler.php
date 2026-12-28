<?php

declare(strict_types=1);

namespace App\Analysis\Application;

use App\Analysis\Domain\AnalysisJob;
use App\Analysis\Domain\AnalysisNotQueued;
use App\Analysis\Domain\AnalysisQueue;
use App\Analysis\Domain\FileAnalyses;
use App\Analysis\Domain\FileAnalysis;
use App\Git\Domain\RepositoryRef;
use App\Git\Domain\SourceFileNotFound;
use App\Git\Domain\SourcePath;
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
 * Caso de uso (command): pide el análisis de un archivo. Requiere el permiso RunAnalysis.
 *
 * Solo autoriza, valida y encola. El estado `pending` se guarda ANTES de encolar.
 */
final readonly class RequestFileAnalysisHandler
{
    public function __construct(
        private OrganizationAccess $access,
        private ProjectRepository $projects,
        private FileAnalyses $analyses,
        private AnalysisQueue $queue,
        private Clock $clock,
    ) {
    }

    /**
     * @throws ProjectNotFound       si el proyecto no existe en la organización
     * @throws UnsupportedRepository si la URL del proyecto no es de GitHub
     * @throws SourceFileNotFound    si la ruta no es analizable
     */
    public function __invoke(RequestFileAnalysisCommand $command): void
    {
        $organizationId = OrganizationId::fromString($command->organizationId);
        $actorId = UserId::fromString($command->actorId);
        $projectId = ProjectId::fromString($command->projectId);

        $this->access->assertCan($organizationId, $actorId, Permission::RunAnalysis);

        $project = $this->projects->ofId($organizationId, $projectId) ?? throw ProjectNotFound::create();
        RepositoryRef::fromUrl($project->repositoryUrl());

        if (!SourcePath::isAnalyzable($command->path)) {
            throw SourceFileNotFound::create();
        }

        $previous = $this->analyses->ofPath($organizationId, $projectId, $command->path);
        $now = $this->clock->now();
        if (true === $previous?->isInProgress($now)) {
            return;
        }

        $pending = FileAnalysis::pending($organizationId, $projectId, $command->path, $now, $previous);
        $this->analyses->save($pending);

        try {
            $this->queue->enqueue(new AnalysisJob($organizationId, $projectId, $command->path, $actorId));
        } catch (AnalysisNotQueued $failure) {
            $this->analyses->save($pending->failed($failure->getMessage(), $this->clock->now()));
        }
    }
}
