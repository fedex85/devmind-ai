<?php

declare(strict_types=1);

namespace App\Analysis\Application;

use App\Analysis\Domain\FileAnalysis;
use App\Project\Domain\Project;

/**
 * Lectura (CQRS) para la página del informe de un archivo.
 */
final readonly class FileReportView
{
    public function __construct(
        public Project $project,
        public FileAnalysis $analysis,
        public bool $inProgress,
    ) {
    }
}
