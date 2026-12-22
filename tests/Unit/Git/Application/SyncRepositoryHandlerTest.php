<?php

declare(strict_types=1);

namespace App\Tests\Unit\Git\Application;

use App\Git\Application\SyncRepositoryCommand;
use App\Git\Application\SyncRepositoryHandler;
use App\Git\Domain\Branch;
use App\Git\Domain\BranchKind;
use App\Git\Domain\CommitSummary;
use App\Git\Domain\RepositoryNotFound;
use App\Git\Domain\RepositorySnapshot;
use App\Git\Domain\RepositoryUnavailable;
use App\Git\Domain\SyncStatus;
use App\Git\Domain\Tag;
use App\Git\Domain\UnsupportedRepository;
use App\Identity\Domain\UserId;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectEvent;
use App\Project\Domain\ProjectId;
use App\Tests\Support\FakeRepositoryReader;
use App\Tests\Support\FixedClock;
use App\Tests\Support\InMemoryProjectEventLog;
use App\Tests\Support\InMemoryProjectRepository;
use App\Tests\Support\InMemoryRepositorySnapshots;
use App\Tests\Support\LegacyProject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SyncRepositoryHandlerTest extends TestCase
{
    private InMemoryProjectRepository $projects;
    private InMemoryRepositorySnapshots $snapshots;
    private InMemoryProjectEventLog $events;
    private FakeRepositoryReader $reader;
    private SyncRepositoryHandler $handler;
    private OrganizationId $organizationId;
    private UserId $requestedBy;

    protected function setUp(): void
    {
        $this->projects = new InMemoryProjectRepository();
        $this->snapshots = new InMemoryRepositorySnapshots();
        $this->events = new InMemoryProjectEventLog();
        $this->reader = new FakeRepositoryReader();
        $this->handler = new SyncRepositoryHandler($this->projects, $this->reader, $this->snapshots, $this->events, new FixedClock());
        $this->organizationId = OrganizationId::generate();
        $this->requestedBy = UserId::generate();
    }

    #[Test]
    public function savesASyncedSnapshotWithClassifiedBranchesTagsAndCommits(): void
    {
        $project = $this->project();
        $this->reader->branches = [new Branch('main', BranchKind::Main, 'a1'), new Branch('feature/login', BranchKind::Feature, 'b2')];
        $this->reader->tags = [new Tag('v1.0.0', 'a1')];
        $this->reader->commits = [$this->commit('a1')];

        ($this->handler)($this->command($project));

        $snapshot = $this->snapshots->ofProject($this->organizationId, $project->id()) ?? self::fail('No se guardó la foto.');
        self::assertSame(SyncStatus::Synced, $snapshot->status);
        self::assertSame(BranchKind::Main, $snapshot->branches[0]->kind);
        self::assertSame(BranchKind::Feature, $snapshot->branches[1]->kind);
        self::assertSame('v1.0.0', $snapshot->tags[0]->name);
        self::assertSame('a1', $snapshot->commits[0]->sha);
        self::assertSame('2026-12-18T10:00:00+00:00', $snapshot->syncedAt?->format(\DATE_ATOM));
        self::assertNull($snapshot->error);
        self::assertSame(['acme/payments'], array_values(array_unique($this->reader->requestedRefs)));
    }

    #[Test]
    public function recordsTheSyncedEventWithTheCountsAndWhoRequestedIt(): void
    {
        $project = $this->project();
        $this->reader->branches = [new Branch('main', BranchKind::Main, 'a1'), new Branch('develop', BranchKind::Develop, 'b2')];
        $this->reader->tags = [new Tag('v1.0.0', 'a1')];
        $this->reader->commits = [$this->commit('a1')];

        ($this->handler)($this->command($project));

        $events = $this->events->forProject($this->organizationId, $project->id());
        self::assertCount(1, $events);
        self::assertSame(ProjectEvent::REPOSITORY_SYNCED, $events[0]->type);
        self::assertSame('API de pagos', $events[0]->payload['name']);
        self::assertSame(2, $events[0]->payload['branches']);
        self::assertSame(1, $events[0]->payload['tags']);
        self::assertSame(1, $events[0]->payload['commits']);
        self::assertSame($this->requestedBy->value, $events[0]->payload['requestedBy']);
    }

    #[Test]
    public function keepsOnlyTheLatestThirtyCommits(): void
    {
        $project = $this->project();
        $this->reader->commits = array_map(fn (int $n): CommitSummary => $this->commit(\sprintf('sha%02d', $n)), range(1, 40));

        ($this->handler)($this->command($project));

        $snapshot = $this->snapshots->ofProject($this->organizationId, $project->id()) ?? self::fail('No se guardó la foto.');
        self::assertSame(30, $this->reader->requestedLimit);
        self::assertCount(30, $snapshot->commits);
        self::assertSame('sha01', $snapshot->commits[0]->sha);
    }

    #[Test]
    #[DataProvider('expectedFailures')]
    public function anExpectedGitHubFailureLeavesAFailedSnapshotKeepingThePreviousData(\DomainException $failure): void
    {
        $project = $this->project();
        $this->snapshots->save(RepositorySnapshot::synced(
            $this->organizationId,
            $project->id(),
            [new Branch('main', BranchKind::Main, 'a1')],
            [new Tag('v1.0.0', 'a1')],
            [$this->commit('a1')],
            new \DateTimeImmutable('2026-12-10T10:00:00+00:00'),
        ));
        $this->reader->failure = $failure;

        ($this->handler)($this->command($project));

        $snapshot = $this->snapshots->ofProject($this->organizationId, $project->id()) ?? self::fail('No se guardó la foto.');
        self::assertSame(SyncStatus::Failed, $snapshot->status);
        self::assertSame($failure->getMessage(), $snapshot->error);
        self::assertCount(1, $snapshot->branches);
        self::assertCount(1, $snapshot->tags);
        self::assertCount(1, $snapshot->commits);

        $events = $this->events->forProject($this->organizationId, $project->id());
        self::assertCount(1, $events);
        self::assertSame(ProjectEvent::REPOSITORY_SYNC_FAILED, $events[0]->type);
        self::assertSame($failure->getMessage(), $events[0]->payload['error']);
        self::assertSame($this->requestedBy->value, $events[0]->payload['requestedBy']);
    }

    /**
     * @return iterable<string, array{\DomainException}>
     */
    public static function expectedFailures(): iterable
    {
        yield 'repositorio inexistente o privado' => [RepositoryNotFound::create()];
        yield 'GitHub no disponible' => [RepositoryUnavailable::create()];
        yield 'límite de peticiones' => [RepositoryUnavailable::rateLimited()];
    }

    #[Test]
    public function aProjectWhoseUrlIsNotGitHubEndsAsFailedWithoutCallingTheReader(): void
    {
        $project = LegacyProject::withUrl($this->organizationId, 'https://gitlab.com/acme/payments');
        $this->projects->save($project);

        ($this->handler)($this->command($project));

        $snapshot = $this->snapshots->ofProject($this->organizationId, $project->id()) ?? self::fail('No se guardó la foto.');
        self::assertSame(SyncStatus::Failed, $snapshot->status);
        self::assertSame(UnsupportedRepository::create()->getMessage(), $snapshot->error);
        self::assertSame([], $this->reader->requestedRefs);
    }

    #[Test]
    public function anUnexpectedErrorIsNotSwallowedSoTheWorkerCanRetry(): void
    {
        $project = $this->project();
        $this->reader->failure = new \RuntimeException('fallo inesperado');

        try {
            ($this->handler)($this->command($project));
            self::fail('Un error inesperado debe propagarse.');
        } catch (\RuntimeException) {
            self::assertNull($this->snapshots->ofProject($this->organizationId, $project->id()));
            self::assertSame([], $this->events->all());
        }
    }

    #[Test]
    public function aProjectThatDoesNotExistDoesNothing(): void
    {
        ($this->handler)(new SyncRepositoryCommand($this->organizationId->value, ProjectId::generate()->value, $this->requestedBy->value));

        self::assertSame([], $this->reader->requestedRefs);
        self::assertSame([], $this->events->all());
    }

    #[Test]
    public function aProjectOfAnotherOrganizationDoesNothing(): void
    {
        $project = $this->project();
        $otherOrganization = OrganizationId::generate();

        ($this->handler)(new SyncRepositoryCommand($otherOrganization->value, $project->id()->value, $this->requestedBy->value));

        self::assertNull($this->snapshots->ofProject($otherOrganization, $project->id()));
        self::assertNull($this->snapshots->ofProject($this->organizationId, $project->id()));
        self::assertSame([], $this->events->all());
    }

    private function project(): Project
    {
        $project = Project::register(ProjectId::generate(), $this->organizationId, 'API de pagos', 'https://github.com/acme/payments', new \DateTimeImmutable('2026-12-01T09:00:00+00:00'));
        $this->projects->save($project);

        return $project;
    }

    private function command(Project $project): SyncRepositoryCommand
    {
        return new SyncRepositoryCommand($this->organizationId->value, $project->id()->value, $this->requestedBy->value);
    }

    private function commit(string $sha): CommitSummary
    {
        return new CommitSummary($sha, 'Ana', 'Mensaje de '.$sha, new \DateTimeImmutable('2026-12-17T10:00:00+00:00'));
    }
}
