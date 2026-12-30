<?php

declare(strict_types=1);

namespace App\Incident\Domain;

/**
 * Lo que propone la IA para una incidencia: una causa probable y qué hacer, en orden.
 */
final readonly class Suggestion
{
    /**
     * @param list<string> $steps
     */
    public function __construct(
        public string $probableCause,
        public array $steps,
    ) {
        if ('' === $probableCause || [] === $steps) {
            throw new \InvalidArgumentException('Una sugerencia necesita una causa y al menos un paso.');
        }
    }
}
