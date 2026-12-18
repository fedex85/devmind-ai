<?php

declare(strict_types=1);

namespace App\Tests\Unit\Project\Application;

use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\Membership;
use App\Organization\Domain\MembershipId;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Project\Application\GetOrganizationDashboardHandler;
use App\Project\Application\GetOrganizationDashboardQuery;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectEvent;
use App\Project\Domain\ProjectId;
use App\Tests\Support\AccessFixture;
use App\Tests\Support\InMemoryProjectEventLog;
use App\Tests\Support\InMemoryProjectRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class GetOrganizationDashboardHandlerTest extends TestCase
{
    private AccessFixture $fixture;
    private InMemoryProjectRepository $projects;
    private InMemoryProjectEventLog $events;
    private GetOrganizationDashboardHandler $handler;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->projects = new InMemoryProjectRepository();
        $this->events = new InMemoryProjectEventLog();
        $this->handler = new GetOrganizationDashboardHandler(
            $this->fixture->access(),
            $this->fixture->organizations,
            $this->fixture->memberships,
            $this->projects,
            $this->events,
        );
    }

    #[Test]
    public function aViewerSeesTheFiguresOfItsOrganizationOnly(): void
    {
        $acme = $this->fixture->organization('acme');
        $globex = $this->fixture->organization('globex');
        $viewer = $this->fixture->member($acme, Role::Viewer);
        $this->fixture->member($acme, Role::Admin);
        $this->fixture->member($acme, Role::Developer);
        $this->fixture->member($acme, Role::Viewer);
        $this->fixture->member($globex, Role::Admin);
        $this->projects->save($this->project($acme, 'API'));
        $this->projects->save($this->project($acme, 'Web'));
        $this->projects->save($this->project($globex, 'Secreto de Globex'));

        $dashboard = ($this->handler)(new GetOrganizationDashboardQuery($viewer->value, $acme->value));

        self::assertTrue($dashboard->organizationId->equals($acme));
        self::assertSame('Acme', $dashboard->organizationName);
        self::assertSame(Role::Viewer, $dashboard->actorRole);
        self::assertSame(2, $dashboard->projectCount);
        self::assertSame(['admin' => 1, 'developer' => 1, 'viewer' => 2], $dashboard->membersByRole);
    }

    #[Test]
    public function anOrganizationWithoutProjectsOrActivityShowsZerosAndNoEvents(): void
    {
        $acme = $this->fixture->organization('acme');
        $admin = $this->fixture->member($acme, Role::Admin);

        $dashboard = ($this->handler)(new GetOrganizationDashboardQuery($admin->value, $acme->value));

        self::assertSame(0, $dashboard->projectCount);
        self::assertSame(['admin' => 1, 'developer' => 0, 'viewer' => 0], $dashboard->membersByRole);
        self::assertSame([], $dashboard->recentActivity);
    }

    #[Test]
    public function recentActivityIsLimitedToTenEventsOfTheOrganizationNewestFirst(): void
    {
        $acme = $this->fixture->organization('acme');
        $globex = $this->fixture->organization('globex');
        $viewer = $this->fixture->member($acme, Role::Viewer);
        $start = new \DateTimeImmutable('2026-12-18T00:00:00+00:00');
        for ($i = 0; $i < 12; ++$i) {
            $this->events->record(new ProjectEvent($acme, ProjectId::generate(), ProjectEvent::REGISTERED, ['n' => $i], $start->modify(\sprintf('+%d minutes', $i))));
        }
        $this->events->record(new ProjectEvent($globex, ProjectId::generate(), ProjectEvent::REGISTERED, ['n' => 99], $start->modify('+1 day')));

        $dashboard = ($this->handler)(new GetOrganizationDashboardQuery($viewer->value, $acme->value));

        self::assertCount(10, $dashboard->recentActivity);
        self::assertSame(11, $dashboard->recentActivity[0]->payload['n']);
        self::assertSame(2, $dashboard->recentActivity[9]->payload['n']);
        foreach ($dashboard->recentActivity as $event) {
            self::assertTrue($event->organizationId->equals($acme));
        }
    }

    #[Test]
    public function aStrangerCannotSeeTheDashboard(): void
    {
        $acme = $this->fixture->organization('acme');

        $this->expectException(AccessDenied::class);

        ($this->handler)(new GetOrganizationDashboardQuery($this->fixture->user()->value, $acme->value));
    }

    #[Test]
    public function aMemberOfAnotherOrganizationCannotSeeTheDashboard(): void
    {
        $acme = $this->fixture->organization('acme');
        $globex = $this->fixture->organization('globex');
        $viewerOfAcme = $this->fixture->member($acme, Role::Viewer);

        $this->expectException(AccessDenied::class);

        ($this->handler)(new GetOrganizationDashboardQuery($viewerOfAcme->value, $globex->value));
    }

    #[Test]
    public function aNonexistentOrganizationIsDeniedExactlyLikeAForeignOne(): void
    {
        $user = $this->fixture->user();

        $this->expectException(AccessDenied::class);

        ($this->handler)(new GetOrganizationDashboardQuery($user->value, OrganizationId::generate()->value));
    }

    #[Test]
    public function anOrphanMembershipIsDeniedInsteadOfBreaking(): void
    {
        $user = $this->fixture->user();
        $missing = OrganizationId::generate();
        $this->fixture->memberships->save(Membership::join(MembershipId::generate(), $missing, $user, Role::Admin, new \DateTimeImmutable()));

        $this->expectException(AccessDenied::class);

        ($this->handler)(new GetOrganizationDashboardQuery($user->value, $missing->value));
    }

    private function project(OrganizationId $organizationId, string $name): Project
    {
        return Project::register(ProjectId::generate(), $organizationId, $name, 'https://github.com/acme/repo.git', new \DateTimeImmutable());
    }
}
