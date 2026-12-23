<?php

declare(strict_types=1);

namespace App\Tests\Unit\Analysis\Application;

use App\Analysis\Application\GetFileReportHandler;
use App\Analysis\Application\GetFileReportQuery;
use App\Analysis\Domain\FileAnalysis;
use App\Git\Domain\SourceFileNotFound;
use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectId;
use App\Project\Domain\ProjectNotFound;
use App\Tests\Support\AccessFixture;
use App\Tests\Support\FixedClock;
use App\Tests\Support\InMemoryFileAnalyses;
use App\Tests\Support\InMemoryProjectRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class GetFileReportHandlerTest extends TestCase
{
    private AccessFixture $fixture;
    private GetFileReportHandler $handler;
    private OrganizationId $organizationId;
    private Project $project;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $clock = new FixedClock();
        $analyses = new InMemoryFileAnalyses();
        $projects = new InMemoryProjectRepository();
        $this->handler = new GetFileReportHandler($this->fixture->access(), $projects, $analyses, $clock);

        $this->organizationId = $this->fixture->organization();
        $this->project = Project::register(ProjectId::generate(), $this->organizationId, 'billing-api', 'https://github.com/acme/billing-api', new \DateTimeImmutable());
        $projects->save($this->project);
        $analyses->save(FileAnalysis::pending($this->organizationId, $this->project->id(), 'src/A.php', $clock->now()));
    }

    #[Test]
    public function aViewerSeesTheAnalysisOfAFile(): void
    {
        $actor = $this->fixture->member($this->organizationId, Role::Viewer);

        $view = ($this->handler)(new GetFileReportQuery($actor->value, $this->organizationId->value, $this->project->id()->value, 'src/A.php'));

        self::assertSame('billing-api', $view->project->name());
        self::assertSame('src/A.php', $view->analysis->path);
        self::assertTrue($view->inProgress);
    }

    #[Test]
    public function aFileThatWasNeverAnalyzedHasNoReport(): void
    {
        $actor = $this->fixture->member($this->organizationId, Role::Viewer);
        $this->expectException(SourceFileNotFound::class);

        ($this->handler)(new GetFileReportQuery($actor->value, $this->organizationId->value, $this->project->id()->value, 'src/B.php'));
    }

    #[Test]
    public function someoneOutsideTheOrganizationIsDenied(): void
    {
        $this->expectException(AccessDenied::class);

        ($this->handler)(new GetFileReportQuery($this->fixture->user()->value, $this->organizationId->value, $this->project->id()->value, 'src/A.php'));
    }

    #[Test]
    public function aProjectOfAnotherOrganizationDoesNotExist(): void
    {
        $other = $this->fixture->organization('otra');
        $this->expectException(ProjectNotFound::class);

        ($this->handler)(new GetFileReportQuery($this->fixture->member($other, Role::Admin)->value, $other->value, $this->project->id()->value, 'src/A.php'));
    }
}
