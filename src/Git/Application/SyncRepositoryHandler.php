<?php

declare(strict_types=1);

namespace App\Git\Application;

use App\Git\Domain\RepositoryNotFound;
use App\Git\Domain\RepositoryReader;
use App\Git\Domain\RepositoryRef;
use App\Git\Domain\RepositorySnapshot;
use App\Git\Domain\RepositorySnapshots;
use App\Git\Domain\RepositoryUnavailable;
use App\Git\Domain\UnsupportedRepository;
use App\Identity\Domain\UserId;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectEvent;
use App\Project\Domain\ProjectEventLog;
use App\Project\Domain\ProjectId;
use App\Project\Domain\ProjectRepository;
use App\Shared\Domain\Clock;

/**
 * Caso de uso (command) que ejecuta el worker: lee ramas, tags y commits recientes y guarda la foto.
 *
 * No comprueba permisos: ya se comprobaron al solicitar la sincronización (RequestRepositorySyncHandler).
 * Los fallos esperados (repositorio inexistente, GitHub caído, URL no admitida) quedan en la foto como
 * `failed` y NO se relanzan: reintentarlos en bucle no los arreglaría. Un error inesperado sí se propaga.
 */
final readonly class SyncRepositoryHandler
{
    private const COMMITS = 30;

    public function __construct(
        private ProjectRepository $projects,
        private RepositoryReader $reader,
        private RepositorySnapshots $snapshots,
        private ProjectEventLog $events,
        private Clock $clock,
    ) {
    }

    public function __invoke(SyncRepositoryCommand $command): void
    {
        $organizationId = OrganizationId::fromString($command->organizationId);
        $projectId = ProjectId::fromString($command->projectId);
        $requestedBy = UserId::fromString($command->requestedBy);

        $project = $this->projects->ofId($organizationId, $projectId);
        if (null === $project) {
            // El proyecto pudo borrarse entre la solicitud y la ejecución: no hay nada que sincronizar.
            return;
        }

        $previous = $this->snapshots->ofProject($organizationId, $projectId);

        try {
            $ref = RepositoryRef::fromUrl($project->repositoryUrl());
            $branches = $this->reader->branches($ref);
            $tags = $this->reader->tags($ref);
            $commits = $this->reader->recentCommits($ref, self::COMMITS);
        } catch (RepositoryNotFound|RepositoryUnavailable|UnsupportedRepository $failure) {
            $now = $this->clock->now();
            $this->snapshots->save(
                RepositorySnapshot::failed($organizationId, $projectId, $failure->getMessage(), $now)->withPreviousData($previous),
            );
            $this->events->record(ProjectEvent::repositorySyncFailed($project, $failure->getMessage(), $requestedBy, $now));

            return;
        }

        $now = $this->clock->now();
        $this->snapshots->save(RepositorySnapshot::synced($organizationId, $projectId, $branches, $tags, $commits, $now));
        $this->events->record(ProjectEvent::repositorySynced($project, \count($branches), \count($tags), \count($commits), $requestedBy, $now));
    }
}
