<?php

declare(strict_types=1);

namespace App\Incident\Domain;

use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;

/**
 * Agregado raíz: un problema de un proyecto, con todas las veces que ha ocurrido.
 *
 * El número de apariciones lo calcula quien guarda las apariciones y se recibe ya hecho: así repetir
 * un registro no lo altera. No es `final`: Doctrine genera proxies que extienden la entidad.
 */
class Incident
{
    private const MAX_RESOLUTION = 1000;

    private function __construct(
        private IncidentId $id,
        private OrganizationId $organizationId,
        private ProjectId $projectId,
        private string $fingerprint,
        private string $exceptionClass,
        private string $message,
        private ?string $file,
        private ?int $line,
        private Severity $severity,
        private IncidentStatus $status,
        private int $occurrences,
        private \DateTimeImmutable $firstSeenAt,
        private \DateTimeImmutable $lastSeenAt,
        private ?\DateTimeImmutable $resolvedAt = null,
        private ?string $resolution = null,
    ) {
    }

    public static function open(
        IncidentId $id,
        OrganizationId $organizationId,
        ProjectId $projectId,
        Fingerprint $fingerprint,
        ErrorReport $report,
        int $occurrences,
    ): self {
        return new self(
            $id,
            $organizationId,
            $projectId,
            $fingerprint->value,
            $report->exceptionClass,
            $report->message,
            $report->file,
            $report->line,
            $report->severity(),
            IncidentStatus::Open,
            $occurrences,
            $report->occurredAt,
            $report->occurredAt,
        );
    }

    /**
     * @param int $occurrences total de apariciones, incluida esta
     */
    public function registerOccurrence(ErrorReport $report, int $occurrences): void
    {
        $this->occurrences = $occurrences;

        if ($report->occurredAt < $this->firstSeenAt) {
            $this->firstSeenAt = $report->occurredAt;
        }

        if ($report->occurredAt > $this->lastSeenAt) {
            $this->lastSeenAt = $report->occurredAt;
            $this->message = $report->message;
            $this->line = $report->line;
        }

        if ($report->severity()->isWorseThan($this->severity)) {
            $this->severity = $report->severity();
        }

        // Un error anterior a la resolución que llega tarde no significa que el problema haya vuelto.
        if (null !== $this->resolvedAt && $report->occurredAt > $this->resolvedAt) {
            $this->status = IncidentStatus::Open;
            $this->resolvedAt = null;
        }
    }

    /**
     * @param string|null $resolution cómo se resolvió; sin nota se conserva la que hubiera de una vez anterior
     */
    public function resolve(\DateTimeImmutable $at, ?string $resolution = null): void
    {
        if (IncidentStatus::Resolved === $this->status) {
            return;
        }

        $this->status = IncidentStatus::Resolved;
        $this->resolvedAt = $at;

        $resolution = mb_substr(trim(SensitiveData::redact(str_replace("\0", ' ', $resolution ?? ''))), 0, self::MAX_RESOLUTION);
        if ('' !== $resolution) {
            $this->resolution = $resolution;
        }
    }

    public function id(): IncidentId
    {
        return $this->id;
    }

    public function organizationId(): OrganizationId
    {
        return $this->organizationId;
    }

    public function projectId(): ProjectId
    {
        return $this->projectId;
    }

    public function fingerprint(): string
    {
        return $this->fingerprint;
    }

    public function exceptionClass(): string
    {
        return $this->exceptionClass;
    }

    public function message(): string
    {
        return $this->message;
    }

    public function file(): ?string
    {
        return $this->file;
    }

    public function line(): ?int
    {
        return $this->line;
    }

    public function severity(): Severity
    {
        return $this->severity;
    }

    public function status(): IncidentStatus
    {
        return $this->status;
    }

    public function occurrences(): int
    {
        return $this->occurrences;
    }

    public function firstSeenAt(): \DateTimeImmutable
    {
        return $this->firstSeenAt;
    }

    public function lastSeenAt(): \DateTimeImmutable
    {
        return $this->lastSeenAt;
    }

    public function resolvedAt(): ?\DateTimeImmutable
    {
        return $this->resolvedAt;
    }

    /** Cómo se resolvió la última vez que alguien lo explicó; se conserva si se reabre. */
    public function resolution(): ?string
    {
        return $this->resolution;
    }
}
