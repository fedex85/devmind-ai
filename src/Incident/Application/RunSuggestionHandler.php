<?php

declare(strict_types=1);

namespace App\Incident\Application;

use App\Incident\Domain\ErrorOccurrences;
use App\Incident\Domain\Fingerprint;
use App\Incident\Domain\Incident;
use App\Incident\Domain\IncidentId;
use App\Incident\Domain\IncidentRepository;
use App\Incident\Domain\SolutionAdvisor;
use App\Incident\Domain\SolutionSuggestion;
use App\Incident\Domain\SolutionSuggestions;
use App\Incident\Domain\SuggestionNotQueued;
use App\Incident\Domain\SuggestionQueue;
use App\Incident\Domain\SuggestionStatus;
use App\Organization\Domain\OrganizationId;
use App\Shared\Domain\Clock;
use App\Shared\Domain\LanguageModelUnavailable;

/**
 * Caso de uso (command) que ejecuta el worker: consulta a la IA y guarda la sugerencia.
 *
 * No comprueba permisos: ya se comprobaron al pedirla. Los fallos esperados quedan como `failed`; un error
 * inesperado se propaga para que Messenger lo reintente.
 */
final readonly class RunSuggestionHandler
{
    private const MAX_ATTEMPTS = 3;
    private const MAX_WAIT_SECONDS = 90;
    private const MAX_SIMILAR = 3;

    public function __construct(
        private IncidentRepository $incidents,
        private ErrorOccurrences $occurrences,
        private SolutionSuggestions $suggestions,
        private SolutionAdvisor $advisor,
        private SuggestionQueue $queue,
        private Clock $clock,
    ) {
    }

    public function __invoke(RunSuggestionCommand $command): void
    {
        $organizationId = OrganizationId::fromString($command->organizationId);
        $incidentId = IncidentId::fromString($command->incidentId);

        $incident = $this->incidents->ofId($organizationId, $incidentId);
        $current = $this->suggestions->ofIncident($organizationId, $incidentId);

        // Si ya no está pendiente, el mensaje es una repetición: no se gasta otra petición.
        if (null === $incident || null === $current || SuggestionStatus::Pending !== $current->status) {
            return;
        }

        $latest = $this->occurrences->latest($organizationId, $incident->projectId(), Fingerprint::fromHash($incident->fingerprint()), 1)[0] ?? null;
        $similar = $this->incidents->solvedLike($incident, self::MAX_SIMILAR);

        try {
            $suggestion = $this->advisor->advise($incident, $latest, $similar);
        } catch (LanguageModelUnavailable $failure) {
            if (!$this->retryLater($command, $current, $failure->retryAfterSeconds)) {
                $this->suggestions->save($current->failed($failure->getMessage(), $this->clock->now()));
            }

            return;
        }

        $this->suggestions->save($current->completed(
            $this->advisor->model(),
            $suggestion,
            array_map(static fn (Incident $solved): IncidentId => $solved->id(), $similar),
            $this->clock->now(),
        ));
    }

    /**
     * Ante un límite con una espera corta, reencola la sugerencia y la deja pendiente.
     */
    private function retryLater(RunSuggestionCommand $command, SolutionSuggestion $current, ?int $waitSeconds): bool
    {
        if (null === $waitSeconds || $waitSeconds > self::MAX_WAIT_SECONDS || $command->attempt >= self::MAX_ATTEMPTS) {
            return false;
        }

        $this->suggestions->save(SolutionSuggestion::pending($current->organizationId, $current->incidentId, $this->clock->now(), $current));

        try {
            $this->queue->enqueue($current->organizationId, $current->incidentId, $command->attempt + 1, $waitSeconds);
        } catch (SuggestionNotQueued) {
            return false;
        }

        return true;
    }
}
