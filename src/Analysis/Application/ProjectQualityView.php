<?php

declare(strict_types=1);

namespace App\Analysis\Application;

use App\Project\Domain\Project;

/**
 * Lectura (CQRS) para la página de calidad. Si `error` no es nulo, no se pudo leer el repositorio y
 * `files` solo contiene los archivos con un análisis guardado.
 */
final readonly class ProjectQualityView
{
    /**
     * @param list<QualityFileView> $files ordenados por ruta
     */
    public function __construct(
        public Project $project,
        public array $files,
        public ?string $error,
    ) {
    }
}
