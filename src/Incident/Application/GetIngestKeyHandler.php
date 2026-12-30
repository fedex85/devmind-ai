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
 * Caso de uso (query): la clave de envío de un proyecto. Requiere el permiso ManageIngestKeys.
 */
final readonly class GetIngestKeyHandler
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
    public function __invoke(GetIngestKeyQuery $query): IngestKeyView
    {
        $organizationId = OrganizationId::fromString($query->organizationId);
        $projectId = ProjectId::fromString($query->projectId);

        $this->access->assertCan($organizationId, UserId::fromString($query->actorId), Permission::ManageIngestKeys);

        $project = $this->projects->ofId($organizationId, $projectId) ?? throw ProjectNotFound::create();

        return new IngestKeyView($project, $this->keys->ofProject($organizationId, $projectId));
    }
}
