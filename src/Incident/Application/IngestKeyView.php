<?php

declare(strict_types=1);

namespace App\Incident\Application;

use App\Incident\Domain\IngestKey;
use App\Project\Domain\Project;

/**
 * Lectura (CQRS) para la página de la clave de envío: el proyecto y su clave activa, si tiene.
 */
final readonly class IngestKeyView
{
    public function __construct(
        public Project $project,
        public ?IngestKey $key,
    ) {
    }
}
