<?php

declare(strict_types=1);

namespace App\Analysis\Application;

use App\Analysis\Domain\AnalysisJob;
use App\Analysis\Domain\AnalysisNotQueued;
use App\Analysis\Domain\AnalysisQueue;
use App\Analysis\Domain\CodeAnalyzer;
use App\Analysis\Domain\FileAnalyses;
use App\Analysis\Domain\FileAnalysis;
use App\Git\Domain\RepositoryRef;
use App\Git\Domain\RepositoryUnavailable;
use App\Git\Domain\SourceFileNotFound;
use App\Git\Domain\SourceFileReader;
use App\Git\Domain\SourceFileTooLarge;
use App\Git\Domain\UnsupportedRepository;
use App\Identity\Domain\UserId;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use App\Project\Domain\ProjectRepository;
use App\Shared\Domain\Clock;
use App\Shared\Domain\LanguageModelUnavailable;

/**
 * Caso de uso (command) que ejecuta el worker: lee el archivo, lo analiza y guarda el resultado.
 *
 * No comprueba permisos: ya se comprobaron al pedirlo. Los fallos esperados quedan como `failed`;
 * un error inesperado se propaga para que Messenger lo reintente.
 */
final readonly class RunFileAnalysisHandler
{
    private const MAX_ATTEMPTS = 3;
    private const MAX_WAIT_SECONDS = 90;

    public function __construct(
        private ProjectRepository $projects,
        private SourceFileReader $reader,
        private CodeAnalyzer $analyzer,
        private FileAnalyses $analyses,
        private AnalysisQueue $queue,
        private Clock $clock,
    ) {
    }

    public function __invoke(RunFileAnalysisCommand $command): void
    {
        $organizationId = OrganizationId::fromString($command->organizationId);
        $projectId = ProjectId::fromString($command->projectId);

        $project = $this->projects->ofId($organizationId, $projectId);
        if (null === $project) {
            return;
        }

        $current = $this->analyses->ofPath($organizationId, $projectId, $command->path)
            ?? FileAnalysis::pending($organizationId, $projectId, $command->path, $this->clock->now());

        try {
            $file = $this->reader->read(RepositoryRef::fromUrl($project->repositoryUrl()), $command->path);

            // El mismo contenido con el mismo modelo daría lo mismo: no se gasta otra petición.
            $report = null !== $current->report && $current->sha === $file->sha && $current->model === $this->analyzer->model()
                ? $current->report
                : $this->analyzer->analyze($file->path, $file->content);
        } catch (LanguageModelUnavailable $failure) {
            if ($this->retryLater($command, $current, $failure->retryAfterSeconds)) {
                return;
            }

            $this->analyses->save($current->failed($failure->getMessage(), $this->clock->now()));

            return;
        } catch (SourceFileNotFound|SourceFileTooLarge|RepositoryUnavailable|UnsupportedRepository $failure) {
            $this->analyses->save($current->failed($failure->getMessage(), $this->clock->now()));

            return;
        }

        $this->analyses->save($current->completed($file->sha, $this->analyzer->model(), $report, $this->clock->now()));
    }

    /**
     * Ante un límite con una espera corta, reencola el análisis y lo deja pendiente.
     */
    private function retryLater(RunFileAnalysisCommand $command, FileAnalysis $current, ?int $waitSeconds): bool
    {
        if (null === $waitSeconds || $waitSeconds > self::MAX_WAIT_SECONDS || $command->attempt >= self::MAX_ATTEMPTS) {
            return false;
        }

        $this->analyses->save(FileAnalysis::pending($current->organizationId, $current->projectId, $current->path, $this->clock->now(), $current));

        try {
            $this->queue->enqueue(
                new AnalysisJob($current->organizationId, $current->projectId, $current->path, UserId::fromString($command->requestedBy), $command->attempt + 1),
                $waitSeconds,
            );
        } catch (AnalysisNotQueued) {
            return false;
        }

        return true;
    }
}
