<?php

declare(strict_types=1);

namespace App\Incident\Application;

use App\Incident\Domain\Incident;

/**
 * Lectura (CQRS) para el dashboard: solo cuenta las incidencias abiertas.
 */
final readonly class IncidentSummary
{
    /**
     * @param list<Incident> $mostRepeated las abiertas con más apariciones, de más a menos
     */
    public function __construct(
        public int $open,
        public int $critical,
        public array $mostRepeated,
    ) {
    }
}
