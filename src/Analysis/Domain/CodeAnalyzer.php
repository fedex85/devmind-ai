<?php

declare(strict_types=1);

namespace App\Analysis\Domain;

use App\Shared\Domain\LanguageModelUnavailable;

/**
 * Puerto de salida: análisis de calidad de un archivo por un modelo de IA.
 */
interface CodeAnalyzer
{
    /** Identifica el modelo: el mismo archivo analizado por otro modelo es otro análisis. */
    public function model(): string;

    /**
     * @throws LanguageModelUnavailable
     */
    public function analyze(string $path, string $code): AnalysisReport;
}
