<?php

declare(strict_types=1);

namespace App\Tests\Unit\Analysis\Application;

use App\Analysis\Application\RequestFileAnalysisCommand;
use App\Analysis\Application\RequestFileAnalysisHandler;
use App\Analysis\Domain\AnalysisNotQueued;
use App\Analysis\Domain\AnalysisStatus;
use App\Git\Domain\SourceFileNotFound;
use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectId;
use App\Project\Domain\ProjectNotFound;
use App\Tests\Support\AccessFixture;
use App\Tests\Support\FixedClock;
use App\Tests\Support\InMemoryAnalysisQueue;
use App\Tests\Support\InMemoryFileAnalyses;
use App\Tests\Support\InMemoryProjectRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RequestFileAnalysisHandlerTest extends TestCase
{
    private AccessFixture $fixture;
    private InMemoryProjectRepository $projects;
    private InMemoryFileAnalyses $analyses;
    private InMemoryAnalysisQueue $queue;
    private RequestFileAnalysisHandler $handler;
    private OrganizationId $organizationId;
    private Project $project;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->projects = new InMemoryProjectRepository();
        $this->analyses = new InMemoryFileAnalyses();
        $this->queue = new InMemoryAnalysisQueue();
        $this->handler = new RequestFileAnalysisHandler($this->fixture->access(), $this->projects, $this->analyses, $this->queue, new FixedClock());

        $this->organizationId = $this->fixture->organization();
        $this->project = Project::register(ProjectId::generate(), $this->organizationId, 'billing-api', 'https://github.com/acme/billing-api', new \DateTimeImmutable());
        $this->projects->save($this->project);
    }

    #[Test]
    public function aDeveloperLeavesAPendingAnalysisAndQueuesIt(): void
    {
        $this->request(Role::Developer, 'src/A.php');

        $analysis = $this->analyses->ofPath($this->organizationId, $this->project->id(), 'src/A.php') ?? self::fail('No se guardó.');
        self::assertSame(AnalysisStatus::Pending, $analysis->status);
        self::assertCount(1, $this->queue->queued);
        self::assertSame('src/A.php', $this->queue->queued[0]['job']->path);
        self::assertSame(1, $this->queue->queued[0]['job']->attempt);
    }

    #[Test]
    public function askingTwiceWhileItIsInProgressQueuesOnce(): void
    {
        $this->request(Role::Developer, 'src/A.php');
        $this->request(Role::Developer, 'src/A.php');

        self::assertCount(1, $this->queue->queued);
    }

    #[Test]
    public function aViewerCannotAskForAnAnalysis(): void
    {
        try {
            $this->request(Role::Viewer, 'src/A.php');
            self::fail('Un lector no debe poder lanzar análisis.');
        } catch (AccessDenied) {
            self::assertSame([], $this->queue->queued);
        }
    }

    #[Test]
    public function aPathThatCannotBeAnalyzedIsRejected(): void
    {
        $this->expectException(SourceFileNotFound::class);

        $this->request(Role::Developer, '../.env');
    }

    #[Test]
    public function aProjectOfAnotherOrganizationDoesNotExist(): void
    {
        $other = $this->fixture->organization('otra');
        $intruder = $this->fixture->member($other, Role::Admin);
        $this->expectException(ProjectNotFound::class);

        ($this->handler)(new RequestFileAnalysisCommand($intruder->value, $other->value, $this->project->id()->value, 'src/A.php'));
    }

    #[Test]
    public function ifTheQueueIsDownTheAnalysisIsFailed(): void
    {
        $this->queue->failure = AnalysisNotQueued::create();

        $this->request(Role::Developer, 'src/A.php');

        $analysis = $this->analyses->ofPath($this->organizationId, $this->project->id(), 'src/A.php') ?? self::fail('No se guardó.');
        self::assertSame(AnalysisStatus::Failed, $analysis->status);
    }

    private function request(Role $role, string $path): void
    {
        $actor = $this->fixture->member($this->organizationId, $role);

        ($this->handler)(new RequestFileAnalysisCommand($actor->value, $this->organizationId->value, $this->project->id()->value, $path));
    }
}
