<?php

declare(strict_types=1);

namespace App\Analysis\Infrastructure;

use App\Analysis\Domain\AnalysisReport;
use App\Analysis\Domain\CodeAnalyzer;
use App\Shared\Domain\LanguageModel;

/**
 * Análisis de código con el modelo de IA configurado (ADR 0010).
 */
final readonly class LanguageModelCodeAnalyzer implements CodeAnalyzer
{
    public function __construct(
        private LanguageModel $model,
        private AnalysisPrompt $prompt,
        private AnalysisReportParser $parser,
    ) {
    }

    public function model(): string
    {
        return $this->model->name();
    }

    public function analyze(string $path, string $code): AnalysisReport
    {
        $answer = $this->model->ask($this->prompt->system(), $this->prompt->user($path, $code), 'code_analysis', $this->prompt->schema());

        return $this->parser->parse($answer, \count(AnalysisPrompt::lines($code)));
    }
}
