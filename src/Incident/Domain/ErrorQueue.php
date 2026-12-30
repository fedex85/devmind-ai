<?php

declare(strict_types=1);

namespace App\Incident\Domain;

use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;

/**
 * Puerto de salida: deja un error en cola para que un worker lo registre.
 */
interface ErrorQueue
{
    /**
     * @throws ErrorNotQueued si la cola no está disponible
     */
    public function enqueue(OrganizationId $organizationId, ProjectId $projectId, ErrorReport $report): void;
}
