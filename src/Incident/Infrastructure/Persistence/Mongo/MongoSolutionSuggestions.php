<?php

declare(strict_types=1);

namespace App\Incident\Infrastructure\Persistence\Mongo;

use App\Incident\Domain\IncidentId;
use App\Incident\Domain\SolutionSuggestion;
use App\Incident\Domain\SolutionSuggestions;
use App\Incident\Domain\Suggestion;
use App\Incident\Domain\SuggestionStatus;
use App\Incident\Infrastructure\Persistence\Mongo\Document\SolutionSuggestionDocument;
use App\Organization\Domain\OrganizationId;
use Doctrine\ODM\MongoDB\DocumentManager;

final readonly class MongoSolutionSuggestions implements SolutionSuggestions
{
    public function __construct(private DocumentManager $documentManager)
    {
    }

    public function save(SolutionSuggestion $suggestion): void
    {
        $document = $this->findDocument($suggestion->organizationId, $suggestion->incidentId);

        if (null === $document) {
            $document = new SolutionSuggestionDocument($suggestion->organizationId->value, $suggestion->incidentId->value);
            $this->documentManager->persist($document);
        }

        $document->status = $suggestion->status->value;
        $document->model = $suggestion->model;
        $document->suggestion = null === $suggestion->suggestion ? null : [
            'probableCause' => $suggestion->suggestion->probableCause,
            'steps' => $suggestion->suggestion->steps,
        ];
        $document->similarIncidentIds = array_map(static fn (IncidentId $id): string => $id->value, $suggestion->similarIncidents);
        $document->error = $suggestion->error;
        $document->requestedAt = $suggestion->requestedAt;
        $document->finishedAt = $suggestion->finishedAt;

        $this->documentManager->flush();
    }

    public function ofIncident(OrganizationId $organizationId, IncidentId $incidentId): ?SolutionSuggestion
    {
        $document = $this->findDocument($organizationId, $incidentId);

        if (null === $document) {
            return null;
        }

        return new SolutionSuggestion(
            $organizationId,
            $incidentId,
            SuggestionStatus::from($document->status),
            $document->model,
            null === $document->suggestion ? null : new Suggestion($document->suggestion['probableCause'], $document->suggestion['steps']),
            array_map(IncidentId::fromString(...), $document->similarIncidentIds),
            $document->error,
            $document->requestedAt ?? new \DateTimeImmutable('@0'),
            $document->finishedAt,
        );
    }

    private function findDocument(OrganizationId $organizationId, IncidentId $incidentId): ?SolutionSuggestionDocument
    {
        return $this->documentManager->getRepository(SolutionSuggestionDocument::class)->findOneBy([
            'organizationId' => $organizationId->value,
            'incidentId' => $incidentId->value,
        ]);
    }
}
