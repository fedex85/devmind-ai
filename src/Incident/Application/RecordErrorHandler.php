<?php

declare(strict_types=1);

namespace App\Incident\Application;

use App\Incident\Domain\ErrorOccurrences;
use App\Incident\Domain\ErrorReport;
use App\Incident\Domain\EventId;
use App\Incident\Domain\Fingerprint;
use App\Incident\Domain\Incident;
use App\Incident\Domain\IncidentId;
use App\Incident\Domain\IncidentRepository;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use App\Project\Domain\ProjectRepository;
use App\Shared\Domain\Clock;
use App\Shared\Domain\TransactionManager;

/**
 * Caso de uso (command): registra un error y abre o actualiza su incidencia.
 *
 * No comprueba permisos: no lo pide un usuario, lo autoriza la clave de envío del proyecto.
 *
 * Se puede repetir sin efectos: la aparición se guarda una vez por evento y el contador se recalcula a
 * partir de ellas. Los fallos se propagan para que el worker reintente, también si otro proceso abre a la
 * vez la misma incidencia.
 */
final readonly class RecordErrorHandler
{
    public function __construct(
        private ProjectRepository $projects,
        private IncidentRepository $incidents,
        private ErrorOccurrences $occurrences,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {
    }

    public function __invoke(RecordErrorCommand $command): void
    {
        $organizationId = OrganizationId::fromString($command->organizationId);
        $projectId = ProjectId::fromString($command->projectId);

        if (null === $this->projects->ofId($organizationId, $projectId)) {
            return;
        }

        $report = ErrorReport::create(
            EventId::fromString($command->eventId),
            $command->level,
            $command->exceptionClass,
            $command->message,
            $command->file,
            $command->line,
            $command->trace,
            $command->environment,
            // El reloj del emisor puede ir adelantado: un error no ocurre en el futuro.
            min(new \DateTimeImmutable($command->occurredAt), $this->clock->now()),
        );
        $fingerprint = Fingerprint::ofReport($report);

        $this->occurrences->save($organizationId, $projectId, $fingerprint, $report);

        $this->transactions->transactional(function () use ($organizationId, $projectId, $fingerprint, $report): void {
            $incident = $this->incidents->lockByFingerprint($organizationId, $projectId, $fingerprint);
            // Se cuenta con la fila bloqueada: el último en guardar ve todas las apariciones.
            $total = $this->occurrences->count($organizationId, $projectId, $fingerprint);

            if (null === $incident) {
                $incident = Incident::open(IncidentId::generate(), $organizationId, $projectId, $fingerprint, $report, $total);
            } else {
                $incident->registerOccurrence($report, $total);
            }

            $this->incidents->save($incident);
        });
    }
}
