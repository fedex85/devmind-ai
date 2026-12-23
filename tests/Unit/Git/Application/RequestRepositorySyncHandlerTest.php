<?php

declare(strict_types=1);

namespace App\Tests\Unit\Git\Application;

use App\Git\Application\RequestRepositorySyncCommand;
use App\Git\Application\RequestRepositorySyncHandler;
use App\Git\Domain\Branch;
use App\Git\Domain\BranchKind;
use App\Git\Domain\RepositorySnapshot;
use App\Git\Domain\RepositorySyncNotQueued;
use App\Git\Domain\SyncStatus;
use App\Git\Domain\UnsupportedRepository;
use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectId;
use App\Project\Domain\ProjectNotFound;
use App\Tests\Support\AccessFixture;
use App\Tests\Support\FixedClock;
use App\Tests\Support\InMemoryProjectRepository;
use App\Tests\Support\InMemoryRepositorySnapshots;
use App\Tests\Support\InMemoryRepositorySyncQueue;
use App\Tests\Support\LegacyProject;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RequestRepositorySyncHandlerTest extends TestCase
{
    private AccessFixture $fixture;
    private InMemoryProjectRepository $projects;
    private InMemoryRepositorySnapshots $snapshots;
    private InMemoryRepositorySyncQueue $queue;
    private RequestRepositorySyncHandler $handler;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->projects = new InMemoryProjectRepository();
        $this->snapshots = new InMemoryRepositorySnapshots();
        $this->queue = new InMemoryRepositorySyncQueue();
        $this->handler = new RequestRepositorySyncHandler($this->fixture->access(), $this->projects, $this->snapshots, $this->queue, new FixedClock());
    }

    #[Test]
    public function aDeveloperLeavesAPendingSnapshotAndQueuesTheSync(): void
    {
        $organizationId = $this->fixture->organization();
        $developer = $this->fixture->member($organizationId, Role::Developer);
        $project = $this->project($organizationId);

        ($this->handler)(new RequestRepositorySyncCommand($developer->value, $organizationId->value, $project->id()->value));

        $snapshot = $this->snapshots->ofProject($organizationId, $project->id()) ?? self::fail('No se guardó la foto.');
        self::assertSame(SyncStatus::Pending, $snapshot->status);

        $queued = $this->queue->all();
        self::assertCount(1, $queued);
        self::assertTrue($queued[0]['organizationId']->equals($organizationId));
        self::assertTrue($queued[0]['projectId']->equals($project->id()));
        self::assertTrue($queued[0]['requestedBy']->equals($developer));
    }

    #[Test]
    public function anAdminCanAlsoRequestTheSync(): void
    {
        $organizationId = $this->fixture->organization();
        $admin = $this->fixture->member($organizationId, Role::Admin);
        $project = $this->project($organizationId);

        ($this->handler)(new RequestRepositorySyncCommand($admin->value, $organizationId->value, $project->id()->value));

        self::assertCount(1, $this->queue->all());
    }

    #[Test]
    public function aViewerCannotRequestTheSyncAndNothingIsQueuedOrSaved(): void
    {
        $organizationId = $this->fixture->organization();
        $viewer = $this->fixture->member($organizationId, Role::Viewer);
        $project = $this->project($organizationId);

        try {
            ($this->handler)(new RequestRepositorySyncCommand($viewer->value, $organizationId->value, $project->id()->value));
            self::fail('Un lector no debe poder sincronizar repositorios.');
        } catch (AccessDenied) {
            self::assertSame([], $this->queue->all());
            self::assertNull($this->snapshots->ofProject($organizationId, $project->id()));
        }
    }

    #[Test]
    public function aStrangerGetsAccessDeniedEvenForAProjectThatDoesNotExist(): void
    {
        $organizationId = $this->fixture->organization();

        $this->expectException(AccessDenied::class);

        ($this->handler)(new RequestRepositorySyncCommand($this->fixture->user()->value, $organizationId->value, ProjectId::generate()->value));
    }

    #[Test]
    public function aProjectOfAnotherOrganizationIsNotFound(): void
    {
        $acme = $this->fixture->organization('acme');
        $globex = $this->fixture->organization('globex');
        $adminOfGlobex = $this->fixture->member($globex, Role::Admin);
        $projectOfAcme = $this->project($acme);

        try {
            ($this->handler)(new RequestRepositorySyncCommand($adminOfGlobex->value, $globex->value, $projectOfAcme->id()->value));
            self::fail('Un proyecto ajeno debe tratarse como inexistente.');
        } catch (ProjectNotFound) {
            self::assertSame([], $this->queue->all());
            self::assertNull($this->snapshots->ofProject($acme, $projectOfAcme->id()));
        }
    }

    #[Test]
    public function aProjectThatDoesNotExistIsNotFound(): void
    {
        $organizationId = $this->fixture->organization();
        $admin = $this->fixture->member($organizationId, Role::Admin);

        $this->expectException(ProjectNotFound::class);

        ($this->handler)(new RequestRepositorySyncCommand($admin->value, $organizationId->value, ProjectId::generate()->value));
    }

    #[Test]
    public function aRepositoryThatIsNotOnGitHubIsRejectedWithoutQueueingOrSaving(): void
    {
        $organizationId = $this->fixture->organization();
        $admin = $this->fixture->member($organizationId, Role::Admin);
        $project = LegacyProject::withUrl($organizationId, 'https://gitlab.com/acme/payments');
        $this->projects->save($project);

        try {
            ($this->handler)(new RequestRepositorySyncCommand($admin->value, $organizationId->value, $project->id()->value));
            self::fail('Solo se admiten repositorios de GitHub.');
        } catch (UnsupportedRepository) {
            self::assertSame([], $this->queue->all());
            self::assertNull($this->snapshots->ofProject($organizationId, $project->id()));
        }
    }

    #[Test]
    public function aNewRequestKeepsTheDataOfThePreviousSnapshot(): void
    {
        $organizationId = $this->fixture->organization();
        $admin = $this->fixture->member($organizationId, Role::Admin);
        $project = $this->project($organizationId);
        $this->snapshots->save(RepositorySnapshot::synced(
            $organizationId,
            $project->id(),
            [new Branch('main', BranchKind::Main, 'a1')],
            [],
            [],
            new \DateTimeImmutable('2026-12-10T10:00:00+00:00'),
        ));

        ($this->handler)(new RequestRepositorySyncCommand($admin->value, $organizationId->value, $project->id()->value));

        $snapshot = $this->snapshots->ofProject($organizationId, $project->id()) ?? self::fail('No se guardó la foto.');
        self::assertSame(SyncStatus::Pending, $snapshot->status);
        self::assertCount(1, $snapshot->branches);
        self::assertSame('main', $snapshot->branches[0]->name);
    }

    #[Test]
    public function anUnreachableQueueLeavesAFailedSnapshotThatKeepsThePreviousData(): void
    {
        $organizationId = $this->fixture->organization();
        $admin = $this->fixture->member($organizationId, Role::Admin);
        $project = $this->project($organizationId);
        $this->snapshots->save(RepositorySnapshot::synced(
            $organizationId,
            $project->id(),
            [new Branch('main', BranchKind::Main, 'a1')],
            [],
            [],
            new \DateTimeImmutable('2026-12-10T10:00:00+00:00'),
        ));
        $this->queue->failure = RepositorySyncNotQueued::create();

        ($this->handler)(new RequestRepositorySyncCommand($admin->value, $organizationId->value, $project->id()->value));

        $snapshot = $this->snapshots->ofProject($organizationId, $project->id()) ?? self::fail('No se guardó la foto.');
        self::assertSame(SyncStatus::Failed, $snapshot->status);
        self::assertSame('No se pudo iniciar la sincronización. Inténtalo de nuevo en unos minutos.', $snapshot->error);
        self::assertEquals(new \DateTimeImmutable('2026-12-18T10:00:00+00:00'), $snapshot->syncedAt);
        self::assertCount(1, $snapshot->branches);
    }

    #[Test]
    public function aSecondRequestWhileOneIsInProgressQueuesNothing(): void
    {
        $organizationId = $this->fixture->organization();
        $admin = $this->fixture->member($organizationId, Role::Admin);
        $project = $this->project($organizationId);
        $command = new RequestRepositorySyncCommand($admin->value, $organizationId->value, $project->id()->value);

        ($this->handler)($command);
        ($this->handler)($command);

        self::assertCount(1, $this->queue->all());
    }

    #[Test]
    public function aRequestThatGotStuckCanBeLaunchedAgain(): void
    {
        $organizationId = $this->fixture->organization();
        $admin = $this->fixture->member($organizationId, Role::Admin);
        $project = $this->project($organizationId);
        $this->snapshots->save(RepositorySnapshot::pending($organizationId, $project->id(), new \DateTimeImmutable('2026-12-18T09:54:00+00:00')));

        ($this->handler)(new RequestRepositorySyncCommand($admin->value, $organizationId->value, $project->id()->value));

        self::assertCount(1, $this->queue->all());
    }

    private function project(OrganizationId $organizationId): Project
    {
        $project = Project::register(ProjectId::generate(), $organizationId, 'API de pagos', 'https://github.com/acme/payments', new \DateTimeImmutable('2026-12-01T09:00:00+00:00'));
        $this->projects->save($project);

        return $project;
    }
}
