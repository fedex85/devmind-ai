<?php

declare(strict_types=1);

namespace App\Project\Infrastructure\Persistence\Mongo;

use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectEvent;
use App\Project\Domain\ProjectEventLog;
use App\Project\Domain\ProjectId;
use App\Project\Infrastructure\Persistence\Mongo\Document\ProjectEventDocument;
use Doctrine\ODM\MongoDB\DocumentManager;

final readonly class MongoProjectEventLog implements ProjectEventLog
{
    public function __construct(private DocumentManager $documentManager)
    {
    }

    public function record(ProjectEvent $event): void
    {
        $this->documentManager->persist(new ProjectEventDocument(
            $event->organizationId->value,
            $event->projectId->value,
            $event->type,
            $event->payload,
            $event->occurredAt,
        ));
        $this->documentManager->flush();
    }

    public function forProject(OrganizationId $organizationId, ProjectId $projectId): array
    {
        $documents = $this->documentManager->getRepository(ProjectEventDocument::class)->findBy(
            ['organizationId' => $organizationId->value, 'projectId' => $projectId->value],
            ['occurredAt' => 'asc'],
        );

        $events = [];
        foreach ($documents as $document) {
            $events[] = new ProjectEvent(
                OrganizationId::fromString($document->organizationId),
                ProjectId::fromString($document->projectId),
                $document->type,
                $document->payload,
                $document->occurredAt,
            );
        }

        return $events;
    }
}
