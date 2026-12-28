<?php

declare(strict_types=1);

namespace App\Tests\Unit\Git\Domain;

use App\Git\Domain\Branch;
use App\Git\Domain\BranchKind;
use App\Git\Domain\CommitSummary;
use App\Git\Domain\RepositorySnapshot;
use App\Git\Domain\SyncStatus;
use App\Git\Domain\Tag;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RepositorySnapshotTest extends TestCase
{
    #[Test]
    public function pendingStartsEmptyAndWithoutDateOrError(): void
    {
        $snapshot = RepositorySnapshot::pending(OrganizationId::generate(), ProjectId::generate());

        self::assertSame(SyncStatus::Pending, $snapshot->status);
        self::assertSame([], $snapshot->branches);
        self::assertSame([], $snapshot->tags);
        self::assertSame([], $snapshot->commits);
        self::assertNull($snapshot->syncedAt);
        self::assertNull($snapshot->error);
    }

    #[Test]
    public function syncedCarriesTheDataAndTheDate(): void
    {
        $snapshot = $this->synced(OrganizationId::generate(), ProjectId::generate());

        self::assertSame(SyncStatus::Synced, $snapshot->status);
        self::assertCount(2, $snapshot->branches);
        self::assertCount(1, $snapshot->tags);
        self::assertCount(1, $snapshot->commits);
        self::assertSame('2026-12-18T12:00:00+00:00', $snapshot->syncedAt?->format(\DATE_ATOM));
        self::assertNull($snapshot->error);
    }

    #[Test]
    public function failedCarriesTheErrorAndTheDateOfTheAttempt(): void
    {
        $snapshot = RepositorySnapshot::failed(
            OrganizationId::generate(),
            ProjectId::generate(),
            'El repositorio no existe o no es público.',
            new \DateTimeImmutable('2026-12-19T09:00:00+00:00'),
        );

        self::assertSame(SyncStatus::Failed, $snapshot->status);
        self::assertSame('El repositorio no existe o no es público.', $snapshot->error);
        self::assertSame('2026-12-19T09:00:00+00:00', $snapshot->syncedAt?->format(\DATE_ATOM));
        self::assertSame([], $snapshot->branches);
    }

    #[Test]
    public function pendingKeepsThePreviousDataAndItsDate(): void
    {
        $organizationId = OrganizationId::generate();
        $projectId = ProjectId::generate();
        $previous = $this->synced($organizationId, $projectId);

        $pending = RepositorySnapshot::pending($organizationId, $projectId)->withPreviousData($previous);

        self::assertSame(SyncStatus::Pending, $pending->status);
        self::assertSame($previous->branches, $pending->branches);
        self::assertSame($previous->tags, $pending->tags);
        self::assertSame($previous->commits, $pending->commits);
        self::assertSame($previous->syncedAt, $pending->syncedAt);
        self::assertNull($pending->error);
    }

    #[Test]
    public function failedKeepsThePreviousDataButItsOwnErrorAndDate(): void
    {
        $organizationId = OrganizationId::generate();
        $projectId = ProjectId::generate();
        $previous = $this->synced($organizationId, $projectId);
        $failedAt = new \DateTimeImmutable('2026-12-19T09:00:00+00:00');

        $failed = RepositorySnapshot::failed($organizationId, $projectId, 'GitHub no está disponible ahora mismo.', $failedAt)
            ->withPreviousData($previous);

        self::assertSame(SyncStatus::Failed, $failed->status);
        self::assertSame('GitHub no está disponible ahora mismo.', $failed->error);
        self::assertSame($failedAt, $failed->syncedAt);
        self::assertSame($previous->branches, $failed->branches);
        self::assertSame($previous->tags, $failed->tags);
        self::assertSame($previous->commits, $failed->commits);
    }

    #[Test]
    public function withoutPreviousSnapshotNothingChanges(): void
    {
        $failed = RepositorySnapshot::failed(OrganizationId::generate(), ProjectId::generate(), 'Error', new \DateTimeImmutable());

        self::assertSame($failed, $failed->withPreviousData(null));
    }

    #[Test]
    public function aSuccessfulSyncNeverRecoversOldData(): void
    {
        $organizationId = OrganizationId::generate();
        $projectId = ProjectId::generate();
        $emptyRepository = RepositorySnapshot::synced($organizationId, $projectId, [], [], [], new \DateTimeImmutable('2026-12-20T10:00:00+00:00'));

        $result = $emptyRepository->withPreviousData($this->synced($organizationId, $projectId));

        self::assertSame($emptyRepository, $result);
        self::assertSame([], $result->branches);
    }

    #[Test]
    public function refusesPreviousDataFromAnotherProject(): void
    {
        $organizationId = OrganizationId::generate();

        $this->expectException(\InvalidArgumentException::class);

        RepositorySnapshot::pending($organizationId, ProjectId::generate())
            ->withPreviousData($this->synced($organizationId, ProjectId::generate()));
    }

    #[Test]
    public function refusesPreviousDataFromAnotherOrganization(): void
    {
        $projectId = ProjectId::generate();

        $this->expectException(\InvalidArgumentException::class);

        RepositorySnapshot::pending(OrganizationId::generate(), $projectId)
            ->withPreviousData($this->synced(OrganizationId::generate(), $projectId));
    }

    #[Test]
    public function aPendingSnapshotIsInProgressOnlyForFiveMinutes(): void
    {
        $organizationId = OrganizationId::generate();
        $projectId = ProjectId::generate();
        $pending = RepositorySnapshot::pending($organizationId, $projectId, new \DateTimeImmutable('2026-12-18T10:00:00+00:00'))
            ->withPreviousData($this->synced($organizationId, $projectId));

        self::assertTrue($pending->isSyncInProgress(new \DateTimeImmutable('2026-12-18T10:04:59+00:00')));
        self::assertFalse($pending->isSyncInProgress(new \DateTimeImmutable('2026-12-18T10:05:00+00:00')));
    }

    #[Test]
    public function onlyAPendingSnapshotWithARequestDateIsInProgress(): void
    {
        $organizationId = OrganizationId::generate();
        $projectId = ProjectId::generate();
        $now = new \DateTimeImmutable('2026-12-18T12:00:00+00:00');

        self::assertFalse($this->synced($organizationId, $projectId)->isSyncInProgress($now));
        self::assertFalse(RepositorySnapshot::pending($organizationId, $projectId)->isSyncInProgress($now));
    }

    private function synced(OrganizationId $organizationId, ProjectId $projectId): RepositorySnapshot
    {
        return RepositorySnapshot::synced(
            $organizationId,
            $projectId,
            [new Branch('main', BranchKind::Main, 'a1'), new Branch('feature/login', BranchKind::Feature, 'b2')],
            [new Tag('v1.0.0', 'c3')],
            [new CommitSummary('a1', 'Ana', 'Primer commit', new \DateTimeImmutable('2026-12-18T10:00:00+00:00'))],
            new \DateTimeImmutable('2026-12-18T12:00:00+00:00'),
        );
    }
}
