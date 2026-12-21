<?php

declare(strict_types=1);

namespace App\Git\Application;

use App\Git\Domain\RepositorySnapshot;
use App\Project\Domain\Project;

/**
 * Lectura (CQRS) para la página de detalle de un proyecto: el proyecto, su última foto del repositorio
 * (nula si nunca se sincronizó) y si quien mira puede pedir una sincronización.
 */
final readonly class RepositoryOverview
{
    public function __construct(
        public Project $project,
        public ?RepositorySnapshot $snapshot,
        public bool $canSync,
    ) {
    }
}
