<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Incident\Domain\ErrorReport;
use App\Incident\Domain\Incident;
use App\Incident\Domain\SolutionAdvisor;
use App\Incident\Domain\Suggestion;
use App\Shared\Domain\LanguageModelUnavailable;

final class FakeSolutionAdvisor implements SolutionAdvisor
{
    public ?LanguageModelUnavailable $failure = null;

    /** @var list<array{incident: Incident, latest: ?ErrorReport, similar: list<Incident>}> */
    public array $asked = [];

    public function model(): string
    {
        return 'modelo-de-prueba';
    }

    public function advise(Incident $incident, ?ErrorReport $latest, array $similar): Suggestion
    {
        $this->asked[] = ['incident' => $incident, 'latest' => $latest, 'similar' => $similar];

        if (null !== $this->failure) {
            throw $this->failure;
        }

        return new Suggestion('No se valida el pedido.', ['Comprueba que existe.']);
    }
}
