<?php

declare(strict_types=1);

namespace App\Incident\Infrastructure\Persistence\Mongo;

use App\Incident\Domain\ErrorOccurrences;
use App\Incident\Domain\ErrorReport;
use App\Incident\Domain\EventId;
use App\Incident\Domain\Fingerprint;
use App\Incident\Infrastructure\Persistence\Mongo\Document\ErrorOccurrenceDocument;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use Doctrine\ODM\MongoDB\DocumentManager;

final readonly class MongoErrorOccurrences implements ErrorOccurrences
{
    public function __construct(private DocumentManager $documentManager)
    {
    }

    /**
     * El índice único es la garantía final: si dos procesos guardan a la vez el mismo evento, el segundo
     * falla y, al reintentar, encuentra el ya guardado.
     */
    public function save(OrganizationId $organizationId, ProjectId $projectId, Fingerprint $fingerprint, ErrorReport $report): void
    {
        $existing = $this->documentManager->getRepository(ErrorOccurrenceDocument::class)->findOneBy([
            'organizationId' => $organizationId->value,
            'projectId' => $projectId->value,
            'eventId' => $report->eventId->value,
        ]);

        if (null !== $existing) {
            return;
        }

        $this->documentManager->persist(new ErrorOccurrenceDocument(
            $organizationId->value,
            $projectId->value,
            $report->eventId->value,
            $fingerprint->value,
            $report->level->value,
            $report->exceptionClass,
            $report->message,
            $report->file,
            $report->line,
            $report->trace,
            $report->environment,
            $report->occurredAt,
        ));
        $this->documentManager->flush();
    }

    public function count(OrganizationId $organizationId, ProjectId $projectId, Fingerprint $fingerprint): int
    {
        return $this->documentManager->getDocumentCollection(ErrorOccurrenceDocument::class)
            ->countDocuments(self::criteria($organizationId, $projectId, $fingerprint));
    }

    public function latest(OrganizationId $organizationId, ProjectId $projectId, Fingerprint $fingerprint, int $limit): array
    {
        if ($limit < 1) {
            // En Mongo un límite 0 significa «sin límite».
            return [];
        }

        $documents = $this->documentManager->getRepository(ErrorOccurrenceDocument::class)->findBy(
            self::criteria($organizationId, $projectId, $fingerprint),
            ['occurredAt' => 'desc'],
            $limit,
        );

        return array_map($this->toReport(...), $documents);
    }

    /**
     * @return array<string, string>
     */
    private static function criteria(OrganizationId $organizationId, ProjectId $projectId, Fingerprint $fingerprint): array
    {
        return [
            'organizationId' => $organizationId->value,
            'projectId' => $projectId->value,
            'fingerprint' => $fingerprint->value,
        ];
    }

    private function toReport(ErrorOccurrenceDocument $document): ErrorReport
    {
        return ErrorReport::create(
            EventId::fromString($document->eventId),
            $document->level,
            $document->exceptionClass,
            $document->message,
            $document->file,
            $document->line,
            $document->trace,
            $document->environment,
            $document->occurredAt,
        );
    }
}
