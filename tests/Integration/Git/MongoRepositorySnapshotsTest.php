<?php

declare(strict_types=1);

namespace App\Tests\Integration\Git;

use App\Git\Domain\Branch;
use App\Git\Domain\BranchKind;
use App\Git\Domain\CommitSummary;
use App\Git\Domain\RepositorySnapshot;
use App\Git\Domain\SyncStatus;
use App\Git\Domain\Tag;
use App\Git\Infrastructure\Persistence\Mongo\Document\RepositorySnapshotDocument;
use App\Git\Infrastructure\Persistence\Mongo\MongoRepositorySnapshots;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use App\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class MongoRepositorySnapshotsTest extends IntegrationTestCase
{
    #[Test]
    public function savesAndReadsBackBranchesTagsAndCommits(): void
    {
        $snapshots = new MongoRepositorySnapshots($this->documentManager);
        $organizationId = OrganizationId::generate();
        $projectId = ProjectId::generate();

        $snapshots->save($this->synced($organizationId, $projectId));
        $this->documentManager->clear();

        $found = $snapshots->ofProject($organizationId, $projectId);

        self::assertNotNull($found);
        self::assertTrue($found->organizationId->equals($organizationId));
        self::assertTrue($found->projectId->equals($projectId));
        self::assertSame(SyncStatus::Synced, $found->status);
        self::assertNull($found->error);
        self::assertSame(
            (new \DateTimeImmutable('2026-12-18T12:00:00+00:00'))->getTimestamp(),
            $found->syncedAt?->getTimestamp(),
        );

        self::assertCount(3, $found->branches);
        self::assertSame('main', $found->branches[0]->name);
        self::assertSame(BranchKind::Main, $found->branches[0]->kind);
        self::assertSame('a1', $found->branches[0]->headSha);
        self::assertSame(BranchKind::Develop, $found->branches[1]->kind);
        self::assertSame('feature/login', $found->branches[2]->name);
        self::assertSame(BranchKind::Feature, $found->branches[2]->kind);

        self::assertCount(1, $found->tags);
        self::assertSame('v1.0.0', $found->tags[0]->name);
        self::assertSame('c3', $found->tags[0]->sha);

        self::assertCount(2, $found->commits);
        self::assertSame('a1', $found->commits[0]->sha);
        self::assertSame('Ana', $found->commits[0]->authorName);
        self::assertSame('Segundo commit', $found->commits[0]->message);
        self::assertSame(
            (new \DateTimeImmutable('2026-12-18T11:00:00+00:00'))->getTimestamp(),
            $found->commits[0]->committedAt->getTimestamp(),
        );
        self::assertSame('Primer commit', $found->commits[1]->message);
    }

    #[Test]
    public function savingTwiceTheSameProjectKeepsASingleSnapshotWithTheLatestData(): void
    {
        $snapshots = new MongoRepositorySnapshots($this->documentManager);
        $organizationId = OrganizationId::generate();
        $projectId = ProjectId::generate();

        $snapshots->save($this->synced($organizationId, $projectId));
        $this->documentManager->clear();
        $snapshots->save(RepositorySnapshot::synced(
            $organizationId,
            $projectId,
            [new Branch('main', BranchKind::Main, 'z9')],
            [],
            [],
            new \DateTimeImmutable('2026-12-19T08:00:00+00:00'),
        ));
        $this->documentManager->clear();

        $count = $this->documentManager->getDocumentCollection(RepositorySnapshotDocument::class)->countDocuments([
            'organizationId' => $organizationId->value,
            'projectId' => $projectId->value,
        ]);
        $found = $snapshots->ofProject($organizationId, $projectId);

        self::assertSame(1, $count);
        self::assertNotNull($found);
        self::assertCount(1, $found->branches);
        self::assertSame('z9', $found->branches[0]->headSha);
        self::assertSame([], $found->tags);
        self::assertSame([], $found->commits);
    }

    #[Test]
    public function aSnapshotOfAnotherOrganizationWithTheSameProjectIdIsNotReturned(): void
    {
        $snapshots = new MongoRepositorySnapshots($this->documentManager);
        $acme = OrganizationId::generate();
        $globex = OrganizationId::generate();
        $projectId = ProjectId::generate();

        $snapshots->save($this->synced($acme, $projectId));
        $this->documentManager->clear();

        self::assertNotNull($snapshots->ofProject($acme, $projectId));
        self::assertNull($snapshots->ofProject($globex, $projectId));
    }

    #[Test]
    public function aProjectWithoutSnapshotReturnsNull(): void
    {
        $snapshots = new MongoRepositorySnapshots($this->documentManager);

        self::assertNull($snapshots->ofProject(OrganizationId::generate(), ProjectId::generate()));
    }

    #[Test]
    public function aPendingSnapshotWithoutDataKeepsItsEmptyFields(): void
    {
        $snapshots = new MongoRepositorySnapshots($this->documentManager);
        $organizationId = OrganizationId::generate();
        $projectId = ProjectId::generate();

        $snapshots->save(RepositorySnapshot::pending($organizationId, $projectId));
        $this->documentManager->clear();

        $found = $snapshots->ofProject($organizationId, $projectId);

        self::assertNotNull($found);
        self::assertSame(SyncStatus::Pending, $found->status);
        self::assertSame([], $found->branches);
        self::assertSame([], $found->tags);
        self::assertSame([], $found->commits);
        self::assertNull($found->syncedAt);
        self::assertNull($found->error);
    }

    #[Test]
    public function theRequestDateOfAPendingSnapshotIsStored(): void
    {
        $snapshots = new MongoRepositorySnapshots($this->documentManager);
        $organizationId = OrganizationId::generate();
        $projectId = ProjectId::generate();
        $requestedAt = new \DateTimeImmutable('2026-12-19T09:00:00+00:00');

        $snapshots->save(RepositorySnapshot::pending($organizationId, $projectId, $requestedAt));
        $this->documentManager->clear();

        self::assertSame($requestedAt->getTimestamp(), $snapshots->ofProject($organizationId, $projectId)?->requestedAt?->getTimestamp());
    }

    #[Test]
    public function aFailedSnapshotWithPreviousDataKeepsTheBranches(): void
    {
        $snapshots = new MongoRepositorySnapshots($this->documentManager);
        $organizationId = OrganizationId::generate();
        $projectId = ProjectId::generate();

        $snapshots->save($this->synced($organizationId, $projectId));
        $this->documentManager->clear();

        $previous = $snapshots->ofProject($organizationId, $projectId);
        $snapshots->save(
            RepositorySnapshot::failed($organizationId, $projectId, 'GitHub no está disponible ahora mismo.', new \DateTimeImmutable('2026-12-19T09:00:00+00:00'))
                ->withPreviousData($previous),
        );
        $this->documentManager->clear();

        $found = $snapshots->ofProject($organizationId, $projectId);

        self::assertNotNull($found);
        self::assertSame(SyncStatus::Failed, $found->status);
        self::assertSame('GitHub no está disponible ahora mismo.', $found->error);
        self::assertCount(3, $found->branches);
        self::assertCount(1, $found->tags);
        self::assertCount(2, $found->commits);
        self::assertSame(
            (new \DateTimeImmutable('2026-12-19T09:00:00+00:00'))->getTimestamp(),
            $found->syncedAt?->getTimestamp(),
        );
    }

    #[Test]
    public function ofOrganizationReturnsEveryProjectSnapshotOfThatOrganizationOnly(): void
    {
        $snapshots = new MongoRepositorySnapshots($this->documentManager);
        $acme = OrganizationId::generate();
        $globex = OrganizationId::generate();
        $web = ProjectId::generate();
        $api = ProjectId::generate();

        $snapshots->save($this->synced($acme, $web));
        $snapshots->save(RepositorySnapshot::pending($acme, $api));
        $snapshots->save($this->synced($globex, ProjectId::generate()));
        $this->documentManager->clear();

        $found = $snapshots->ofOrganization($acme);

        self::assertCount(2, $found);
        $projectIds = array_map(static fn (RepositorySnapshot $snapshot): string => $snapshot->projectId->value, $found);
        sort($projectIds);
        $expected = [$web->value, $api->value];
        sort($expected);
        self::assertSame($expected, $projectIds);
        foreach ($found as $snapshot) {
            self::assertTrue($snapshot->organizationId->equals($acme));
        }
    }

    #[Test]
    public function ofOrganizationWithoutSnapshotsReturnsAnEmptyList(): void
    {
        $snapshots = new MongoRepositorySnapshots($this->documentManager);

        self::assertSame([], $snapshots->ofOrganization(OrganizationId::generate()));
    }

    private function synced(OrganizationId $organizationId, ProjectId $projectId): RepositorySnapshot
    {
        return RepositorySnapshot::synced(
            $organizationId,
            $projectId,
            [
                new Branch('main', BranchKind::Main, 'a1'),
                new Branch('develop', BranchKind::Develop, 'b2'),
                new Branch('feature/login', BranchKind::Feature, 'c3'),
            ],
            [new Tag('v1.0.0', 'c3')],
            [
                new CommitSummary('a1', 'Ana', 'Segundo commit', new \DateTimeImmutable('2026-12-18T11:00:00+00:00')),
                new CommitSummary('0f', 'Luis', 'Primer commit', new \DateTimeImmutable('2026-12-18T10:00:00+00:00')),
            ],
            new \DateTimeImmutable('2026-12-18T12:00:00+00:00'),
        );
    }
}
