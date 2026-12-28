<?php

declare(strict_types=1);

namespace App\Tests\Unit\Git\Application;

use App\Git\Application\GetRepositoryOverviewHandler;
use App\Git\Application\GetRepositoryOverviewQuery;
use App\Git\Domain\Branch;
use App\Git\Domain\BranchKind;
use App\Git\Domain\RepositorySnapshot;
use App\Git\Domain\SyncStatus;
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class GetRepositoryOverviewHandlerTest extends TestCase
{
    private AccessFixture $fixture;
    private InMemoryProjectRepository $projects;
    private InMemoryRepositorySnapshots $snapshots;
    private GetRepositoryOverviewHandler $handler;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->projects = new InMemoryProjectRepository();
        $this->snapshots = new InMemoryRepositorySnapshots();
        $this->handler = new GetRepositoryOverviewHandler($this->fixture->access(), $this->fixture->memberships, $this->projects, $this->snapshots, new FixedClock());
    }

    /**
     * @return iterable<string, array{Role, bool}>
     */
    public static function rolesAndSyncPermission(): iterable
    {
        yield 'admin' => [Role::Admin, true];
        yield 'developer' => [Role::Developer, true];
        yield 'viewer' => [Role::Viewer, false];
    }

    #[Test]
    #[DataProvider('rolesAndSyncPermission')]
    public function everyMemberSeesTheSnapshotAndOnlyWhoCanSyncIsTold(Role $role, bool $canSync): void
    {
        $organizationId = $this->fixture->organization();
        $member = $this->fixture->member($organizationId, $role);
        $project = $this->project($organizationId);
        $this->snapshots->save(RepositorySnapshot::synced(
            $organizationId,
            $project->id(),
            [new Branch('main', BranchKind::Main, 'a1')],
            [],
            [],
            new \DateTimeImmutable('2026-12-18T10:00:00+00:00'),
        ));

        $overview = ($this->handler)(new GetRepositoryOverviewQuery($member->value, $organizationId->value, $project->id()->value));

        self::assertTrue($overview->project->id()->equals($project->id()));
        self::assertSame(SyncStatus::Synced, $overview->snapshot?->status);
        self::assertCount(1, $overview->snapshot->branches);
        self::assertSame($canSync, $overview->canSync);
    }

    #[Test]
    public function aProjectNeverSyncedHasNoSnapshot(): void
    {
        $organizationId = $this->fixture->organization();
        $viewer = $this->fixture->member($organizationId, Role::Viewer);
        $project = $this->project($organizationId);

        $overview = ($this->handler)(new GetRepositoryOverviewQuery($viewer->value, $organizationId->value, $project->id()->value));

        self::assertNull($overview->snapshot);
    }

    #[Test]
    public function aStrangerGetsAccessDeniedEvenForAProjectThatDoesNotExist(): void
    {
        $organizationId = $this->fixture->organization();

        $this->expectException(AccessDenied::class);

        ($this->handler)(new GetRepositoryOverviewQuery($this->fixture->user()->value, $organizationId->value, ProjectId::generate()->value));
    }

    #[Test]
    public function aProjectOfAnotherOrganizationIsNotFound(): void
    {
        $acme = $this->fixture->organization('acme');
        $globex = $this->fixture->organization('globex');
        $viewerOfGlobex = $this->fixture->member($globex, Role::Viewer);
        $projectOfAcme = $this->project($acme);

        $this->expectException(ProjectNotFound::class);

        ($this->handler)(new GetRepositoryOverviewQuery($viewerOfGlobex->value, $globex->value, $projectOfAcme->id()->value));
    }

    #[Test]
    public function aProjectThatDoesNotExistIsNotFound(): void
    {
        $organizationId = $this->fixture->organization();
        $viewer = $this->fixture->member($organizationId, Role::Viewer);

        $this->expectException(ProjectNotFound::class);

        ($this->handler)(new GetRepositoryOverviewQuery($viewer->value, $organizationId->value, ProjectId::generate()->value));
    }

    #[Test]
    public function theOverviewTellsWhetherASyncIsInProgress(): void
    {
        $organizationId = $this->fixture->organization();
        $viewer = $this->fixture->member($organizationId, Role::Viewer);
        $project = $this->project($organizationId);
        $query = new GetRepositoryOverviewQuery($viewer->value, $organizationId->value, $project->id()->value);

        self::assertFalse(($this->handler)($query)->syncInProgress);

        $this->snapshots->save(RepositorySnapshot::pending($organizationId, $project->id(), new \DateTimeImmutable('2026-12-18T09:59:00+00:00')));

        self::assertTrue(($this->handler)($query)->syncInProgress);
    }

    private function project(OrganizationId $organizationId): Project
    {
        $project = Project::register(ProjectId::generate(), $organizationId, 'API de pagos', 'https://github.com/acme/payments', new \DateTimeImmutable('2026-12-01T09:00:00+00:00'));
        $this->projects->save($project);

        return $project;
    }
}
