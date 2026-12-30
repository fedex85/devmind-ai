<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Analysis\Domain\AnalysisReport;
use App\Analysis\Domain\CodeAnalyzer;
use App\Shared\Domain\LanguageModelUnavailable;

final class FakeCodeAnalyzer implements CodeAnalyzer
{
    public string $model = 'modelo-de-prueba';

    public ?LanguageModelUnavailable $failure = null;

    public int $calls = 0;

    public function model(): string
    {
        return $this->model;
    }

    public function analyze(string $path, string $code): AnalysisReport
    {
        ++$this->calls;

        if (null !== $this->failure) {
            throw $this->failure;
        }

        return new AnalysisReport(80, 'Informe '.$this->calls, []);
    }
}
