<?php

declare(strict_types=1);

namespace App\Git\Infrastructure\Persistence\Mongo;

use App\Git\Domain\Branch;
use App\Git\Domain\BranchKind;
use App\Git\Domain\CommitSummary;
use App\Git\Domain\RepositorySnapshot;
use App\Git\Domain\RepositorySnapshots;
use App\Git\Domain\SyncStatus;
use App\Git\Domain\Tag;
use App\Git\Infrastructure\Persistence\Mongo\Document\RepositorySnapshotDocument;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use Doctrine\ODM\MongoDB\DocumentManager;

final readonly class MongoRepositorySnapshots implements RepositorySnapshots
{
    public function __construct(private DocumentManager $documentManager)
    {
    }

    public function save(RepositorySnapshot $snapshot): void
    {
        $document = $this->findDocument($snapshot->organizationId, $snapshot->projectId);

        if (null === $document) {
            $document = new RepositorySnapshotDocument($snapshot->organizationId->value, $snapshot->projectId->value);
            $this->documentManager->persist($document);
        }

        $document->status = $snapshot->status->value;
        $document->branches = array_map(
            static fn (Branch $branch): array => ['name' => $branch->name, 'kind' => $branch->kind->value, 'headSha' => $branch->headSha],
            $snapshot->branches,
        );
        $document->tags = array_map(
            static fn (Tag $tag): array => ['name' => $tag->name, 'sha' => $tag->sha],
            $snapshot->tags,
        );
        $document->commits = array_map(
            static fn (CommitSummary $commit): array => [
                'sha' => $commit->sha,
                'authorName' => $commit->authorName,
                'message' => $commit->message,
                'committedAt' => $commit->committedAt->format(\DATE_ATOM),
            ],
            $snapshot->commits,
        );
        $document->syncedAt = $snapshot->syncedAt;
        $document->error = $snapshot->error;
        $document->requestedAt = $snapshot->requestedAt;

        $this->documentManager->flush();
    }

    public function ofProject(OrganizationId $organizationId, ProjectId $projectId): ?RepositorySnapshot
    {
        $document = $this->findDocument($organizationId, $projectId);

        return null === $document ? null : $this->toSnapshot($document);
    }

    public function ofOrganization(OrganizationId $organizationId): array
    {
        $documents = $this->documentManager->getRepository(RepositorySnapshotDocument::class)->findBy([
            'organizationId' => $organizationId->value,
        ]);

        return array_map($this->toSnapshot(...), $documents);
    }

    private function findDocument(OrganizationId $organizationId, ProjectId $projectId): ?RepositorySnapshotDocument
    {
        return $this->documentManager->getRepository(RepositorySnapshotDocument::class)->findOneBy([
            'organizationId' => $organizationId->value,
            'projectId' => $projectId->value,
        ]);
    }

    private function toSnapshot(RepositorySnapshotDocument $document): RepositorySnapshot
    {
        return new RepositorySnapshot(
            OrganizationId::fromString($document->organizationId),
            ProjectId::fromString($document->projectId),
            SyncStatus::from($document->status),
            array_map(
                static fn (array $branch): Branch => new Branch($branch['name'], BranchKind::from($branch['kind']), $branch['headSha']),
                $document->branches,
            ),
            array_map(
                static fn (array $tag): Tag => new Tag($tag['name'], $tag['sha']),
                $document->tags,
            ),
            array_map(
                static fn (array $commit): CommitSummary => new CommitSummary(
                    $commit['sha'],
                    $commit['authorName'],
                    $commit['message'],
                    new \DateTimeImmutable($commit['committedAt']),
                ),
                $document->commits,
            ),
            $document->syncedAt,
            $document->error,
            $document->requestedAt,
        );
    }
}
