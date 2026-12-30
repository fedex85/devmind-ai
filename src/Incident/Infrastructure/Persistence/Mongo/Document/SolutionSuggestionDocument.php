<?php

declare(strict_types=1);

namespace App\Incident\Infrastructure\Persistence\Mongo\Document;

/**
 * Modelo de persistencia de MongoDB (mapeado por XML): la sugerencia de una incidencia.
 */
class SolutionSuggestionDocument
{
    public ?string $id = null;

    public string $status = 'pending';

    public ?string $model = null;

    /** @var array{probableCause: string, steps: list<string>}|null */
    public ?array $suggestion = null;

    /** @var list<string> */
    public array $similarIncidentIds = [];

    public ?string $error = null;

    public ?\DateTimeImmutable $requestedAt = null;

    public ?\DateTimeImmutable $finishedAt = null;

    public function __construct(
        public string $organizationId,
        public string $incidentId,
    ) {
    }
}
