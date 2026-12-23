<?php

declare(strict_types=1);

namespace App\Analysis\Domain;

/**
 * Puerto de salida: encola un análisis para que lo ejecute un worker.
 */
interface AnalysisQueue
{
    /**
     * @throws AnalysisNotQueued si la cola no está disponible
     */
    public function enqueue(AnalysisJob $job, int $delaySeconds = 0): void;
}
