<?php

declare(strict_types=1);

namespace App\Git\Domain;

use App\Identity\Domain\UserId;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;

/**
 * Puerto de salida: encola la sincronización de un repositorio para que la ejecute un worker.
 */
interface RepositorySyncQueue
{
    /**
     * @throws RepositorySyncNotQueued si la cola no está disponible
     */
    public function enqueue(OrganizationId $organizationId, ProjectId $projectId, UserId $requestedBy): void;
}
