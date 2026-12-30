<?php

declare(strict_types=1);

namespace App\Incident\Application;

use App\Incident\Domain\Incident;
use App\Incident\Domain\IncidentStatus;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectId;

/**
 * Lectura (CQRS) para la lista de incidencias, con los filtros que se han aplicado de verdad.
 */
final readonly class IncidentListView
{
    /**
     * @param list<Incident>         $incidents
     * @param bool                   $truncated hay más incidencias de las que se muestran
     * @param array<string, Project> $projects  los de la organización, por id
     */
    public function __construct(
        public array $incidents,
        public bool $truncated,
        public array $projects,
        public ?IncidentStatus $status,
        public ?ProjectId $projectId,
    ) {
    }
}
