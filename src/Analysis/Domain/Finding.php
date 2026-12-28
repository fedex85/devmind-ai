<?php

declare(strict_types=1);

namespace App\Analysis\Domain;

/**
 * Un problema detectado. Los textos los escribe un modelo: hay que escaparlos al mostrarlos.
 */
final readonly class Finding
{
    public function __construct(
        public ?int $line,
        public Severity $severity,
        public string $title,
        public string $explanation,
        public string $suggestion,
    ) {
    }
}
