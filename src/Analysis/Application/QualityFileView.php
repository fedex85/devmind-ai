<?php

declare(strict_types=1);

namespace App\Analysis\Application;

use App\Analysis\Domain\FileAnalysis;

/**
 * Un archivo en la página de calidad: su análisis (nulo si nunca se pidió), si está en curso y si el
 * archivo cambió después de analizarlo.
 */
final readonly class QualityFileView
{
    public function __construct(
        public string $path,
        public ?FileAnalysis $analysis,
        public bool $inProgress,
        public bool $outdated,
    ) {
    }
}
