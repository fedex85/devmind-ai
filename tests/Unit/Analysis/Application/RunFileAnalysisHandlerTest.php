<?php

declare(strict_types=1);

namespace App\Tests\Unit\Analysis\Application;

use App\Analysis\Application\RunFileAnalysisCommand;
use App\Analysis\Application\RunFileAnalysisHandler;
use App\Analysis\Domain\AnalysisStatus;
use App\Analysis\Domain\FileAnalysis;
use App\Identity\Domain\UserId;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectId;
use App\Shared\Domain\LanguageModelUnavailable;
use App\Tests\Support\FakeCodeAnalyzer;
use App\Tests\Support\FakeSourceFileReader;
use App\Tests\Support\FixedClock;
use App\Tests\Support\InMemoryAnalysisQueue;
use App\Tests\Support\InMemoryFileAnalyses;
use App\Tests\Support\InMemoryProjectRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RunFileAnalysisHandlerTest extends TestCase
{
    private InMemoryProjectRepository $projects;
    private FakeSourceFileReader $reader;
    private FakeCodeAnalyzer $analyzer;
    private InMemoryFileAnalyses $analyses;
    private InMemoryAnalysisQueue $queue;
    private RunFileAnalysisHandler $handler;
    private OrganizationId $organizationId;
    private Project $project;

    protected function setUp(): void
    {
        $this->projects = new InMemoryProjectRepository();
        $this->reader = new FakeSourceFileReader();
        $this->analyzer = new FakeCodeAnalyzer();
        $this->analyses = new InMemoryFileAnalyses();
        $this->queue = new InMemoryAnalysisQueue();
        $this->handler = new RunFileAnalysisHandler($this->projects, $this->reader, $this->analyzer, $this->analyses, $this->queue, new FixedClock());

        $this->organizationId = OrganizationId::generate();
        $this->project = Project::register(ProjectId::generate(), $this->organizationId, 'billing-api', 'https://github.com/acme/billing-api', new \DateTimeImmutable());
        $this->projects->save($this->project);
        $this->reader->put('src/A.php', 'sha1');
    }

    #[Test]
    public function storesTheReportWithTheShaAndTheModel(): void
    {
        $this->run_();

        $analysis = $this->stored();
        self::assertSame(AnalysisStatus::Completed, $analysis->status);
        self::assertSame('sha1', $analysis->sha);
        self::assertSame('modelo-de-prueba', $analysis->model);
        self::assertSame(80, $analysis->report?->score);
    }

    #[Test]
    public function anUnchangedFileIsNotAnalyzedTwice(): void
    {
        $this->run_();
        $this->run_();

        self::assertSame(1, $this->analyzer->calls);
        self::assertSame(AnalysisStatus::Completed, $this->stored()->status);
    }

    #[Test]
    public function aChangedFileOrAnotherModelIsAnalyzedAgain(): void
    {
        $this->run_();
        $this->reader->put('src/A.php', 'sha2');
        $this->run_();
        $this->analyzer->model = 'otro-modelo';
        $this->run_();

        self::assertSame(3, $this->analyzer->calls);
    }

    #[Test]
    public function aMissingFileFailsWithoutCallingTheModel(): void
    {
        $this->reader->files = [];

        $this->run_();

        self::assertSame(AnalysisStatus::Failed, $this->stored()->status);
        self::assertSame(0, $this->analyzer->calls);
    }

    #[Test]
    public function aShortRateLimitIsRetriedLater(): void
    {
        $this->analyzer->failure = LanguageModelUnavailable::rateLimited(20);

        $this->run_();

        self::assertSame(AnalysisStatus::Pending, $this->stored()->status);
        self::assertCount(1, $this->queue->queued);
        self::assertSame(2, $this->queue->queued[0]['job']->attempt);
        self::assertSame(20, $this->queue->queued[0]['delaySeconds']);
    }

    #[Test]
    public function theThirdAttemptOrALongWaitIsNotRetried(): void
    {
        $this->analyzer->failure = LanguageModelUnavailable::rateLimited(20);
        $this->run_(attempt: 3);
        $this->analyzer->failure = LanguageModelUnavailable::rateLimited(3600);
        $this->run_();

        self::assertSame([], $this->queue->queued);
        self::assertSame(AnalysisStatus::Failed, $this->stored()->status);
    }

    #[Test]
    public function aDeletedProjectIsIgnored(): void
    {
        ($this->handler)(new RunFileAnalysisCommand($this->organizationId->value, ProjectId::generate()->value, 'src/A.php', UserId::generate()->value, 1));

        self::assertSame(0, $this->analyzer->calls);
    }

    private function run_(int $attempt = 1): void
    {
        ($this->handler)(new RunFileAnalysisCommand($this->organizationId->value, $this->project->id()->value, 'src/A.php', UserId::generate()->value, $attempt));
    }

    private function stored(): FileAnalysis
    {
        return $this->analyses->ofPath($this->organizationId, $this->project->id(), 'src/A.php') ?? self::fail('No se guardó.');
    }
}
