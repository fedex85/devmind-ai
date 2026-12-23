<?php

declare(strict_types=1);

namespace App\Tests\Unit\Analysis\Application;

use App\Analysis\Application\GetProjectQualityHandler;
use App\Analysis\Application\GetProjectQualityQuery;
use App\Analysis\Application\ProjectQualityView;
use App\Analysis\Domain\AnalysisReport;
use App\Analysis\Domain\FileAnalysis;
use App\Git\Domain\RepositoryUnavailable;
use App\Identity\Domain\UserId;
use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectId;
use App\Project\Domain\ProjectNotFound;
use App\Tests\Support\AccessFixture;
use App\Tests\Support\FakeSourceFileReader;
use App\Tests\Support\FixedClock;
use App\Tests\Support\InMemoryFileAnalyses;
use App\Tests\Support\InMemoryProjectRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class GetProjectQualityHandlerTest extends TestCase
{
    private AccessFixture $fixture;
    private FakeSourceFileReader $reader;
    private InMemoryFileAnalyses $analyses;
    private FixedClock $clock;
    private GetProjectQualityHandler $handler;
    private OrganizationId $organizationId;
    private Project $project;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->reader = new FakeSourceFileReader();
        $this->analyses = new InMemoryFileAnalyses();
        $this->clock = new FixedClock();
        $projects = new InMemoryProjectRepository();
        $this->handler = new GetProjectQualityHandler($this->fixture->access(), $projects, $this->analyses, $this->reader, $this->clock);

        $this->organizationId = $this->fixture->organization();
        $this->project = Project::register(ProjectId::generate(), $this->organizationId, 'billing-api', 'https://github.com/acme/billing-api', new \DateTimeImmutable());
        $projects->save($this->project);
    }

    #[Test]
    public function aViewerSeesEveryFileWithItsAnalysis(): void
    {
        $this->reader->put('src/A.php', 'sha-a');
        $this->reader->put('src/B.php', 'sha-b-nuevo');
        $this->reader->put('src/C.php', 'sha-c');
        $this->reader->put('src/D.php', 'sha-d');
        $this->analyses->save($this->pending('src/A.php')->completed('sha-a', 'modelo', new AnalysisReport(80, 'Bien', []), $this->clock->now()));
        $this->analyses->save($this->pending('src/B.php')->completed('sha-b', 'modelo', new AnalysisReport(60, 'Regular', []), $this->clock->now()));
        $this->analyses->save($this->pending('src/D.php'));

        $view = $this->quality($this->fixture->member($this->organizationId, Role::Viewer));

        self::assertNull($view->error);
        self::assertSame(['src/A.php', 'src/B.php', 'src/C.php', 'src/D.php'], array_column($view->files, 'path'));
        [$same, $changed, $new, $running] = $view->files;
        self::assertSame(80, $same->analysis?->report?->score);
        self::assertFalse($same->outdated);
        self::assertTrue($changed->outdated);
        self::assertNull($new->analysis);
        self::assertFalse($new->inProgress);
        self::assertTrue($running->inProgress);
    }

    #[Test]
    public function ifGitHubFailsTheSavedAnalysesAreStillShown(): void
    {
        $this->reader->failure = RepositoryUnavailable::rateLimited();
        $this->analyses->save($this->pending('src/A.php')->completed('sha-a', 'modelo', new AnalysisReport(80, 'Bien', []), $this->clock->now()));

        $view = $this->quality($this->fixture->member($this->organizationId, Role::Developer));

        self::assertSame(RepositoryUnavailable::rateLimited()->getMessage(), $view->error);
        self::assertSame(['src/A.php'], array_column($view->files, 'path'));
        self::assertFalse($view->files[0]->outdated);
    }

    #[Test]
    public function someoneOutsideTheOrganizationIsDeniedWithoutAskingGitHub(): void
    {
        try {
            $this->quality($this->fixture->user());
            self::fail('Alguien ajeno no debe ver los archivos.');
        } catch (AccessDenied) {
            self::assertSame(0, $this->reader->listings);
        }
    }

    #[Test]
    public function aProjectOfAnotherOrganizationDoesNotExist(): void
    {
        $other = $this->fixture->organization('otra');
        $this->expectException(ProjectNotFound::class);

        ($this->handler)(new GetProjectQualityQuery($this->fixture->member($other, Role::Admin)->value, $other->value, $this->project->id()->value));
    }

    private function quality(UserId $actor): ProjectQualityView
    {
        return ($this->handler)(new GetProjectQualityQuery($actor->value, $this->organizationId->value, $this->project->id()->value));
    }

    private function pending(string $path): FileAnalysis
    {
        return FileAnalysis::pending($this->organizationId, $this->project->id(), $path, $this->clock->now());
    }
}
