<?php

declare(strict_types=1);

namespace App\Tests\Unit\Git\Application;

use App\Git\Application\GetRepositoryActivityHandler;
use App\Git\Application\GetRepositoryActivityQuery;
use App\Git\Domain\Branch;
use App\Git\Domain\BranchKind;
use App\Git\Domain\CommitSummary;
use App\Git\Domain\RepositorySnapshot;
use App\Git\Domain\SyncStatus;
use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Project\Domain\ProjectId;
use App\Tests\Support\AccessFixture;
use App\Tests\Support\FixedClock;
use App\Tests\Support\InMemoryRepositorySnapshots;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class GetRepositoryActivityHandlerTest extends TestCase
{
    private AccessFixture $fixture;
    private InMemoryRepositorySnapshots $snapshots;
    private GetRepositoryActivityHandler $handler;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->snapshots = new InMemoryRepositorySnapshots();
        // FixedClock: 2026-12-18T10:00:00+00:00.
        $this->handler = new GetRepositoryActivityHandler($this->fixture->access(), $this->snapshots, new FixedClock());
    }

    #[Test]
    public function anOrganizationWithoutRepositoriesGetsThirtyEmptyDaysAndZeroes(): void
    {
        $organizationId = $this->fixture->organization();
        $actor = $this->fixture->member($organizationId, Role::Admin);

        $activity = ($this->handler)(new GetRepositoryActivityQuery($actor->value, $organizationId->value));

        self::assertSame(0, $activity->syncedRepositories);
        self::assertSame(0, $activity->failedRepositories);
        self::assertSame(0, $activity->recentCommits);
        self::assertSame(0, $activity->branches);
        self::assertFalse($activity->hasData());
        self::assertCount(30, $activity->commitsByDay);
        self::assertSame('2026-11-19', $activity->commitsByDay[0]['day']);
        self::assertSame('2026-12-18', $activity->commitsByDay[29]['day']);
        self::assertSame([0], array_values(array_unique(array_column($activity->commitsByDay, 'count'))));
        self::assertSame(['main' => 0, 'develop' => 0, 'feature' => 0, 'release' => 0, 'hotfix' => 0, 'other' => 0], $activity->branchesByKind);
        self::assertSame([], $activity->statusByProject);
    }

    #[Test]
    public function commitsOfEveryRepositoryAreCountedPerDayInsideTheLastThirtyDays(): void
    {
        $organizationId = $this->fixture->organization();
        $actor = $this->fixture->member($organizationId, Role::Developer);
        $this->saveSynced($organizationId, ProjectId::generate(), [], [
            $this->commit('2026-12-18T09:00:00+00:00'),
            $this->commit('2026-12-18T01:00:00+00:00'),
            $this->commit('2026-12-10T12:00:00+00:00'),
            // Fuera de la ventana: hace más de 30 días.
            $this->commit('2026-11-18T23:59:00+00:00'),
        ]);
        $this->saveSynced($organizationId, ProjectId::generate(), [], [
            $this->commit('2026-12-18T05:00:00+00:00'),
            $this->commit('2026-11-19T00:00:00+00:00'),
        ]);

        $activity = ($this->handler)(new GetRepositoryActivityQuery($actor->value, $organizationId->value));

        $byDay = array_column($activity->commitsByDay, 'count', 'day');
        self::assertSame(3, $byDay['2026-12-18']);
        self::assertSame(1, $byDay['2026-12-10']);
        self::assertSame(1, $byDay['2026-11-19']);
        self::assertSame(5, $activity->recentCommits);
        self::assertSame(5, array_sum($byDay));
    }

    #[Test]
    public function commitDaysAreTakenInUtc(): void
    {
        $organizationId = $this->fixture->organization();
        $actor = $this->fixture->member($organizationId, Role::Admin);
        // Las 00:30 del 18 en Madrid son las 23:30 del 17 en UTC: cuenta para el 17.
        $this->saveSynced($organizationId, ProjectId::generate(), [], [
            $this->commit('2026-12-18T00:30:00+01:00'),
        ]);

        $activity = ($this->handler)(new GetRepositoryActivityQuery($actor->value, $organizationId->value));

        $byDay = array_column($activity->commitsByDay, 'count', 'day');
        self::assertSame(1, $byDay['2026-12-17']);
        self::assertSame(0, $byDay['2026-12-18']);
    }

    #[Test]
    public function branchesAreSummedByGitFlowKind(): void
    {
        $organizationId = $this->fixture->organization();
        $actor = $this->fixture->member($organizationId, Role::Admin);
        $this->saveSynced($organizationId, ProjectId::generate(), [
            new Branch('main', BranchKind::Main, 'a'),
            new Branch('develop', BranchKind::Develop, 'b'),
            new Branch('feature/login', BranchKind::Feature, 'c'),
            new Branch('feature/pagos', BranchKind::Feature, 'd'),
        ], []);
        $this->saveSynced($organizationId, ProjectId::generate(), [
            new Branch('main', BranchKind::Main, 'e'),
            new Branch('hotfix/1.0.1', BranchKind::Hotfix, 'f'),
            new Branch('experimento', BranchKind::Other, 'g'),
        ], []);

        $activity = ($this->handler)(new GetRepositoryActivityQuery($actor->value, $organizationId->value));

        self::assertSame(7, $activity->branches);
        self::assertSame(['main' => 2, 'develop' => 1, 'feature' => 2, 'release' => 0, 'hotfix' => 1, 'other' => 1], $activity->branchesByKind);
    }

    #[Test]
    public function aFailedRepositoryKeepsCountingItsLastGoodDataButNotAsSynced(): void
    {
        $organizationId = $this->fixture->organization();
        $actor = $this->fixture->member($organizationId, Role::Admin);
        $synced = ProjectId::generate();
        $failed = ProjectId::generate();
        $pending = ProjectId::generate();

        $this->saveSynced($organizationId, $synced, [new Branch('main', BranchKind::Main, 'a')], [$this->commit('2026-12-17T10:00:00+00:00')]);
        $previous = RepositorySnapshot::synced(
            $organizationId,
            $failed,
            [new Branch('main', BranchKind::Main, 'b')],
            [],
            [$this->commit('2026-12-16T10:00:00+00:00')],
            new \DateTimeImmutable('2026-12-16T11:00:00+00:00'),
        );
        $this->snapshots->save(
            RepositorySnapshot::failed($organizationId, $failed, 'Se agotó el límite de peticiones de GitHub.', new \DateTimeImmutable('2026-12-18T09:00:00+00:00'))
                ->withPreviousData($previous),
        );
        $this->snapshots->save(RepositorySnapshot::pending($organizationId, $pending));

        $activity = ($this->handler)(new GetRepositoryActivityQuery($actor->value, $organizationId->value));

        self::assertSame(1, $activity->syncedRepositories);
        self::assertSame(1, $activity->failedRepositories);
        self::assertSame(2, $activity->recentCommits);
        self::assertSame(2, $activity->branches);
        self::assertTrue($activity->hasData());
        self::assertSame(SyncStatus::Synced, $activity->statusByProject[$synced->value]);
        self::assertSame(SyncStatus::Failed, $activity->statusByProject[$failed->value]);
        self::assertSame(SyncStatus::Pending, $activity->statusByProject[$pending->value]);
    }

    #[Test]
    public function repositoriesOfAnotherOrganizationAreNotCounted(): void
    {
        $acme = $this->fixture->organization('acme');
        $globex = $this->fixture->organization('globex');
        $actor = $this->fixture->member($acme, Role::Admin);
        $this->saveSynced($globex, ProjectId::generate(), [new Branch('main', BranchKind::Main, 'a')], [$this->commit('2026-12-18T09:00:00+00:00')]);

        $activity = ($this->handler)(new GetRepositoryActivityQuery($actor->value, $acme->value));

        self::assertSame(0, $activity->syncedRepositories);
        self::assertSame(0, $activity->recentCommits);
        self::assertSame([], $activity->statusByProject);
    }

    #[Test]
    public function aViewerCanSeeTheActivity(): void
    {
        $organizationId = $this->fixture->organization();
        $viewer = $this->fixture->member($organizationId, Role::Viewer);
        $this->saveSynced($organizationId, ProjectId::generate(), [], [$this->commit('2026-12-18T09:00:00+00:00')]);

        $activity = ($this->handler)(new GetRepositoryActivityQuery($viewer->value, $organizationId->value));

        self::assertSame(1, $activity->recentCommits);
    }

    #[Test]
    public function someoneOutsideTheOrganizationIsDenied(): void
    {
        $organizationId = $this->fixture->organization();
        $outsider = $this->fixture->user();

        $this->expectException(AccessDenied::class);

        ($this->handler)(new GetRepositoryActivityQuery($outsider->value, $organizationId->value));
    }

    /**
     * @param list<Branch>        $branches
     * @param list<CommitSummary> $commits
     */
    private function saveSynced(OrganizationId $organizationId, ProjectId $projectId, array $branches, array $commits): void
    {
        $this->snapshots->save(RepositorySnapshot::synced($organizationId, $projectId, $branches, [], $commits, new \DateTimeImmutable('2026-12-18T09:30:00+00:00')));
    }

    private function commit(string $committedAt): CommitSummary
    {
        return new CommitSummary(bin2hex(random_bytes(4)), 'Ana', 'Un cambio', new \DateTimeImmutable($committedAt));
    }
}
