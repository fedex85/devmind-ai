<?php

declare(strict_types=1);

namespace App\Incident\Domain;

use App\Shared\Domain\LanguageModelUnavailable;

/**
 * Puerto de salida: propone una solución para una incidencia.
 */
interface SolutionAdvisor
{
    public function model(): string;

    /**
     * @param ErrorReport|null $latest  la última aparición, si se conserva
     * @param list<Incident>   $similar incidencias parecidas ya resueltas, con la nota de cómo se resolvieron
     *
     * @throws LanguageModelUnavailable
     */
    public function advise(Incident $incident, ?ErrorReport $latest, array $similar): Suggestion;
}
