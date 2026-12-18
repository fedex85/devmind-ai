<?php

declare(strict_types=1);

namespace App\Tests\Unit\Project\Application;

use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Project\Application\ListProjectsHandler;
use App\Project\Application\ListProjectsQuery;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectId;
use App\Tests\Support\AccessFixture;
use App\Tests\Support\InMemoryProjectRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ListProjectsHandlerTest extends TestCase
{
    private AccessFixture $fixture;
    private InMemoryProjectRepository $projects;
    private ListProjectsHandler $handler;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->projects = new InMemoryProjectRepository();
        $this->handler = new ListProjectsHandler($this->fixture->access(), $this->projects);
    }

    #[Test]
    public function aViewerListsOnlyTheProjectsOfItsOrganization(): void
    {
        $acme = $this->fixture->organization('acme');
        $globex = $this->fixture->organization('globex');
        $viewer = $this->fixture->member($acme, Role::Viewer);
        $this->projects->save($this->project($acme, 'API'));
        $this->projects->save($this->project($acme, 'Web'));
        $this->projects->save($this->project($globex, 'Secreto de Globex'));

        $result = ($this->handler)(new ListProjectsQuery($viewer->value, $acme->value));

        self::assertCount(2, $result);
        foreach ($result as $project) {
            self::assertTrue($project->organizationId()->equals($acme));
        }
    }

    #[Test]
    public function aStrangerCannotListProjects(): void
    {
        $organizationId = $this->fixture->organization();
        $this->projects->save($this->project($organizationId, 'API'));

        $this->expectException(AccessDenied::class);

        ($this->handler)(new ListProjectsQuery($this->fixture->user()->value, $organizationId->value));
    }

    #[Test]
    public function aMemberOfAnotherOrganizationCannotListProjects(): void
    {
        $acme = $this->fixture->organization('acme');
        $globex = $this->fixture->organization('globex');
        $viewerOfAcme = $this->fixture->member($acme, Role::Viewer);
        $this->projects->save($this->project($globex, 'Secreto de Globex'));

        $this->expectException(AccessDenied::class);

        ($this->handler)(new ListProjectsQuery($viewerOfAcme->value, $globex->value));
    }

    #[Test]
    public function returnsNothingForAnOrganizationWithoutProjects(): void
    {
        $organizationId = $this->fixture->organization();
        $viewer = $this->fixture->member($organizationId, Role::Viewer);

        self::assertSame([], ($this->handler)(new ListProjectsQuery($viewer->value, $organizationId->value)));
    }

    private function project(OrganizationId $organizationId, string $name): Project
    {
        return Project::register(ProjectId::generate(), $organizationId, $name, 'https://github.com/acme/repo.git', new \DateTimeImmutable());
    }
}
