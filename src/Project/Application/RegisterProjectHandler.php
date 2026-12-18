<?php

declare(strict_types=1);

namespace App\Project\Application;

use App\Identity\Domain\UserId;
use App\Organization\Application\OrganizationAccess;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectAlreadyRegistered;
use App\Project\Domain\ProjectEvent;
use App\Project\Domain\ProjectEventLog;
use App\Project\Domain\ProjectId;
use App\Project\Domain\ProjectRepository;
use App\Shared\Domain\Clock;

/**
 * Caso de uso (command): registra un proyecto en una organización. Requiere el permiso RegisterProject.
 *
 * Escribe en PostgreSQL (dato transaccional) y después en MongoDB (histórico). No hay transacción
 * distribuida entre ambas: ver ADR 0003 para el compromiso de consistencia y su evolución con Messenger.
 */
final readonly class RegisterProjectHandler
{
    public function __construct(
        private OrganizationAccess $access,
        private ProjectRepository $projects,
        private ProjectEventLog $events,
        private Clock $clock,
    ) {
    }

    public function __invoke(RegisterProjectCommand $command): ProjectId
    {
        $organizationId = OrganizationId::fromString($command->organizationId);
        $actorId = UserId::fromString($command->actorId);

        // La autorización va primero: quien no pertenece a la organización no averigua nada de ella.
        $this->access->assertCan($organizationId, $actorId, Permission::RegisterProject);

        $now = $this->clock->now();
        $project = Project::register(ProjectId::generate(), $organizationId, $command->name, $command->repositoryUrl, $now);

        // Se compara con el nombre ya normalizado por el dominio.
        if ($this->projects->existsWithName($organizationId, $project->name())) {
            throw ProjectAlreadyRegistered::withName($project->name());
        }

        $this->projects->save($project);
        $this->events->record(ProjectEvent::registered($project, $actorId, $now));

        return $project->id();
    }
}
