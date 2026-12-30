<?php

declare(strict_types=1);

namespace App\Analysis\Infrastructure;

use App\Analysis\Domain\AnalysisReport;
use App\Analysis\Domain\Finding;
use App\Analysis\Domain\Severity;
use App\Shared\Domain\LanguageModelUnavailable;

/**
 * Valida el JSON que devuelve un modelo antes de convertirlo en un informe: no es de fiar.
 */
final readonly class AnalysisReportParser
{
    private const MAX_FINDINGS = 20;

    /**
     * @param int $lineCount líneas del archivo analizado, para descartar números inventados
     */
    public function parse(string $json, int $lineCount): AnalysisReport
    {
        $data = json_decode($json, true);

        if (!\is_array($data)) {
            throw LanguageModelUnavailable::invalidAnswer();
        }

        $score = $data['score'] ?? null;
        $items = $data['findings'] ?? null;

        if (!\is_int($score) || $score < 0 || $score > 100 || !\is_array($items)) {
            throw LanguageModelUnavailable::invalidAnswer();
        }

        $findings = [];

        foreach (\array_slice(array_values($items), 0, self::MAX_FINDINGS) as $item) {
            if (!\is_array($item)) {
                throw LanguageModelUnavailable::invalidAnswer();
            }

            $severity = Severity::tryFrom(self::text($item, 'severity')) ?? throw LanguageModelUnavailable::invalidAnswer();
            $line = $item['line'] ?? null;

            $findings[] = new Finding(
                \is_int($line) && $line >= 1 && $line <= $lineCount ? $line : null,
                $severity,
                self::text($item, 'title'),
                self::text($item, 'explanation'),
                self::text($item, 'suggestion'),
            );
        }

        return new AnalysisReport($score, self::text($data, 'summary'), $findings);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function text(array $data, string $key): string
    {
        $value = $data[$key] ?? null;

        return \is_string($value) ? $value : throw LanguageModelUnavailable::invalidAnswer();
    }
}
