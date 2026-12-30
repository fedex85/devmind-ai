<?php

declare(strict_types=1);

namespace App\Incident\Application;

use App\Incident\Domain\ErrorReport;
use App\Incident\Domain\Incident;
use App\Incident\Domain\SolutionSuggestion;
use App\Project\Domain\Project;

/**
 * Lectura (CQRS) para el detalle de una incidencia. El proyecto es nulo si ya no existe.
 */
final readonly class IncidentDetailView
{
    /**
     * @param list<ErrorReport> $occurrences      las últimas, de la más reciente a la más antigua
     * @param list<Incident>    $similarIncidents las que tuvo en cuenta la sugerencia y todavía existen
     */
    public function __construct(
        public Incident $incident,
        public ?Project $project,
        public array $occurrences,
        public ?SolutionSuggestion $suggestion,
        public bool $suggestionInProgress,
        public array $similarIncidents,
    ) {
    }
}
