<?php

declare(strict_types=1);

namespace App\Incident\Domain;

use App\Organization\Domain\OrganizationId;

/**
 * Estado de la sugerencia de una incidencia: hay una como máximo.
 *
 * `model`, `suggestion` y `similarIncidents` son los de la última correcta: se conservan mientras se pide
 * otra o si falla.
 */
final readonly class SolutionSuggestion
{
    /** Pasado este tiempo, una sugerencia pendiente se considera atascada y puede volver a pedirse. */
    private const IN_PROGRESS_FOR = '+5 minutes';

    /**
     * @param list<IncidentId> $similarIncidents las que se tuvieron en cuenta
     */
    public function __construct(
        public OrganizationId $organizationId,
        public IncidentId $incidentId,
        public SuggestionStatus $status,
        public ?string $model,
        public ?Suggestion $suggestion,
        public array $similarIncidents,
        public ?string $error,
        public \DateTimeImmutable $requestedAt,
        public ?\DateTimeImmutable $finishedAt,
    ) {
    }

    public static function pending(OrganizationId $organizationId, IncidentId $incidentId, \DateTimeImmutable $requestedAt, ?self $previous = null): self
    {
        return new self(
            $organizationId,
            $incidentId,
            SuggestionStatus::Pending,
            $previous?->model,
            $previous?->suggestion,
            $previous->similarIncidents ?? [],
            null,
            $requestedAt,
            null,
        );
    }

    /**
     * @param list<IncidentId> $similarIncidents
     */
    public function completed(string $model, Suggestion $suggestion, array $similarIncidents, \DateTimeImmutable $finishedAt): self
    {
        return new self($this->organizationId, $this->incidentId, SuggestionStatus::Completed, $model, $suggestion, $similarIncidents, null, $this->requestedAt, $finishedAt);
    }

    /**
     * @param string $error mensaje del dominio, escrito para el usuario
     */
    public function failed(string $error, \DateTimeImmutable $finishedAt): self
    {
        return new self($this->organizationId, $this->incidentId, SuggestionStatus::Failed, $this->model, $this->suggestion, $this->similarIncidents, $error, $this->requestedAt, $finishedAt);
    }

    public function isInProgress(\DateTimeImmutable $now): bool
    {
        return SuggestionStatus::Pending === $this->status && $now < $this->requestedAt->modify(self::IN_PROGRESS_FOR);
    }
}
