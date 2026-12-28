<?php

declare(strict_types=1);

namespace App\Analysis\Domain;

final readonly class AnalysisReport
{
    /**
     * @param int           $score    calidad de 0 (peor) a 100 (mejor)
     * @param list<Finding> $findings
     */
    public function __construct(
        public int $score,
        public string $summary,
        public array $findings,
    ) {
        if ($score < 0 || $score > 100) {
            throw new \InvalidArgumentException('La puntuación debe estar entre 0 y 100.');
        }
    }
}
