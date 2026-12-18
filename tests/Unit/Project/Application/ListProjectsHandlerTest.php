<?php

declare(strict_types=1);

namespace App\Tests\Unit\Project\Application;

use App\Organization\Domain\OrganizationId;
use App\Project\Application\ListProjectsHandler;
use App\Project\Application\ListProjectsQuery;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectId;
use App\Tests\Support\InMemoryProjectRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ListProjectsHandlerTest extends TestCase
{
    #[Test]
    public function listsOnlyTheProjectsOfTheRequestedOrganization(): void
    {
        $projects = new InMemoryProjectRepository();
        $acme = OrganizationId::generate();
        $globex = OrganizationId::generate();

        $projects->save($this->project($acme, 'API'));
        $projects->save($this->project($acme, 'Web'));
        $projects->save($this->project($globex, 'Secreto de Globex'));

        $result = (new ListProjectsHandler($projects))(new ListProjectsQuery($acme->value));

        self::assertCount(2, $result);
        foreach ($result as $project) {
            self::assertTrue($project->organizationId()->equals($acme));
        }
    }

    #[Test]
    public function returnsNothingForAnOrganizationWithoutProjects(): void
    {
        $result = (new ListProjectsHandler(new InMemoryProjectRepository()))(new ListProjectsQuery(OrganizationId::generate()->value));

        self::assertSame([], $result);
    }

    private function project(OrganizationId $organizationId, string $name): Project
    {
        return Project::register(ProjectId::generate(), $organizationId, $name, 'https://github.com/acme/repo.git', new \DateTimeImmutable());
    }
}
