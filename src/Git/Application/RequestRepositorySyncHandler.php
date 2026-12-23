<?php

declare(strict_types=1);

namespace App\Git\Application;

use App\Git\Domain\RepositoryRef;
use App\Git\Domain\RepositorySnapshot;
use App\Git\Domain\RepositorySnapshots;
use App\Git\Domain\RepositorySyncNotQueued;
use App\Git\Domain\RepositorySyncQueue;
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
 * Caso de uso (command): pide la sincronización de un repositorio. Requiere el permiso SyncRepositories.
 *
 * Solo autoriza, valida y encola: la lectura de GitHub la hace después un worker (SyncRepositoryHandler).
 * La foto `pending` se guarda ANTES de encolar para que el worker nunca pueda ser pisado por ella.
 * Mientras haya una sincronización en curso, pedir otra no hace nada (GitHub limita las peticiones).
 * Si la cola no responde, la foto pasa a `failed`: nadie va a procesar ese `pending`.
 */
final readonly class RequestRepositorySyncHandler
{
    public function __construct(
        private OrganizationAccess $access,
        private ProjectRepository $projects,
        private RepositorySnapshots $snapshots,
        private RepositorySyncQueue $queue,
        private Clock $clock,
    ) {
    }

    /**
     * @throws ProjectNotFound       si el proyecto no existe en la organización
     * @throws UnsupportedRepository si la URL del proyecto no es de GitHub
     */
    public function __invoke(RequestRepositorySyncCommand $command): void
    {
        $organizationId = OrganizationId::fromString($command->organizationId);
        $actorId = UserId::fromString($command->actorId);
        $projectId = ProjectId::fromString($command->projectId);

        // La autorización va primero: quien no pertenece a la organización no averigua nada de ella.
        $this->access->assertCan($organizationId, $actorId, Permission::SyncRepositories);

        $project = $this->projects->ofId($organizationId, $projectId) ?? throw ProjectNotFound::create();

        // Se rechaza aquí, en línea, lo que el worker no podría leer: así no se encola trabajo inútil.
        RepositoryRef::fromUrl($project->repositoryUrl());

        $previous = $this->snapshots->ofProject($organizationId, $projectId);
        $now = $this->clock->now();
        if (true === $previous?->isSyncInProgress($now)) {
            return;
        }

        $this->snapshots->save(RepositorySnapshot::pending($organizationId, $projectId, $now)->withPreviousData($previous));

        try {
            $this->queue->enqueue($organizationId, $projectId, $actorId);
        } catch (RepositorySyncNotQueued $failure) {
            $this->snapshots->save(
                RepositorySnapshot::failed($organizationId, $projectId, $failure->getMessage(), $this->clock->now())->withPreviousData($previous),
            );
        }
    }
}
