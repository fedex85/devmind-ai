<?php

declare(strict_types=1);

namespace App\Incident\Application;

use App\Identity\Domain\UserId;
use App\Incident\Domain\IngestKey;
use App\Incident\Domain\IngestKeyId;
use App\Incident\Domain\IngestKeyRepository;
use App\Incident\Domain\IngestKeySecret;
use App\Organization\Application\OrganizationAccess;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;
use App\Project\Domain\ProjectId;
use App\Project\Domain\ProjectNotFound;
use App\Project\Domain\ProjectRepository;
use App\Shared\Domain\Clock;

/**
 * Caso de uso (command): genera la clave de envío de un proyecto, o la sustituye si ya tenía una.
 * Requiere el permiso ManageIngestKeys. Devuelve la clave en claro: es la única vez que se puede ver.
 */
final readonly class IssueIngestKeyHandler
{
    public function __construct(
        private OrganizationAccess $access,
        private ProjectRepository $projects,
        private IngestKeyRepository $keys,
        private Clock $clock,
    ) {
    }

    /**
     * @throws ProjectNotFound si el proyecto no existe en la organización
     */
    public function __invoke(IssueIngestKeyCommand $command): string
    {
        $organizationId = OrganizationId::fromString($command->organizationId);
        $projectId = ProjectId::fromString($command->projectId);

        $this->access->assertCan($organizationId, UserId::fromString($command->actorId), Permission::ManageIngestKeys);

        if (null === $this->projects->ofId($organizationId, $projectId)) {
            throw ProjectNotFound::create();
        }

        $secret = IngestKeySecret::generate();
        $now = $this->clock->now();
        $key = $this->keys->ofProject($organizationId, $projectId);

        if (null === $key) {
            $key = IngestKey::issue(IngestKeyId::generate(), $organizationId, $projectId, $secret, $now);
        } else {
            $key->rotate($secret, $now);
        }

        $this->keys->save($key);

        return $secret->reveal();
    }
}
