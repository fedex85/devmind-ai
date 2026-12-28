<?php

declare(strict_types=1);

namespace App\Analysis\Application;

/**
 * Modelo de lectura: calidad del código de una organización para el dashboard, según el último informe
 * correcto de cada archivo analizado.
 */
final readonly class QualitySummary
{
    /**
     * @param int|null     $averageScore     nulo si no hay ningún informe
     * @param list<string> $analyzedProjects ids de los proyectos con algún informe
     */
    public function __construct(
        public int $analyzedFiles,
        public ?int $averageScore,
        public int $highFindings,
        public array $analyzedProjects,
    ) {
    }

    public function hasData(): bool
    {
        return $this->analyzedFiles > 0;
    }
}
