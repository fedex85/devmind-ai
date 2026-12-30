<?php

declare(strict_types=1);

namespace App\Incident\Application;

use App\Identity\Domain\UserId;
use App\Incident\Domain\IngestKeyRepository;
use App\Organization\Application\OrganizationAccess;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;
use App\Project\Domain\ProjectId;
use App\Project\Domain\ProjectNotFound;
use App\Project\Domain\ProjectRepository;

/**
 * Caso de uso (command): el proyecto deja de aceptar errores. Requiere el permiso ManageIngestKeys.
 */
final readonly class RevokeIngestKeyHandler
{
    public function __construct(
        private OrganizationAccess $access,
        private ProjectRepository $projects,
        private IngestKeyRepository $keys,
    ) {
    }

    /**
     * @throws ProjectNotFound si el proyecto no existe en la organización
     */
    public function __invoke(RevokeIngestKeyCommand $command): void
    {
        $organizationId = OrganizationId::fromString($command->organizationId);
        $projectId = ProjectId::fromString($command->projectId);

        $this->access->assertCan($organizationId, UserId::fromString($command->actorId), Permission::ManageIngestKeys);

        if (null === $this->projects->ofId($organizationId, $projectId)) {
            throw ProjectNotFound::create();
        }

        $key = $this->keys->ofProject($organizationId, $projectId);
        if (null !== $key) {
            $this->keys->remove($key);
        }
    }
}
