<?php

declare(strict_types=1);

namespace App\Incident\Application;

final readonly class ListIncidentsQuery
{
    /**
     * Los filtros llegan de la URL tal cual: uno que no se entiende se ignora.
     */
    public function __construct(
        public string $actorId,
        public string $organizationId,
        public ?string $status = null,
        public ?string $projectId = null,
    ) {
    }
}
