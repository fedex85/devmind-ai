<?php

declare(strict_types=1);

namespace App\Tests\Unit\Review\Application;

use App\Git\Domain\PullRequestReader;
use App\Git\Domain\RepositoryNotFound;
use App\Git\Domain\RepositoryUnavailable;
use App\Identity\Domain\UserId;
use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectId;
use App\Project\Domain\ProjectNotFound;
use App\Review\Application\ListPullRequestsHandler;
use App\Review\Application\ListPullRequestsQuery;
use App\Review\Application\PullRequestListView;
use App\Tests\Support\AccessFixture;
use App\Tests\Support\FakePullRequestReader;
use App\Tests\Support\InMemoryProjectRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ListPullRequestsHandlerTest extends TestCase
{
    private AccessFixture $fixture;
    private FakePullRequestReader $reader;
    private InMemoryProjectRepository $projects;
    private OrganizationId $organizationId;
    private Project $project;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->reader = new FakePullRequestReader();
        $this->projects = new InMemoryProjectRepository();
        $this->organizationId = $this->fixture->organization();
        $this->project = $this->register($this->organizationId);
    }

    #[Test]
    public function aViewerSeesTheOpenPullRequestsOfTheRepository(): void
    {
        $this->reader->put(48);
        $this->reader->put(47);

        $view = $this->list($this->fixture->member($this->organizationId, Role::Viewer), $this->project);

        self::assertSame($this->project, $view->project);
        self::assertSame([48, 47], array_column($view->pullRequests, 'number'));
        self::assertNull($view->error);
        self::assertFalse($view->truncated);
        self::assertSame(['acme/billing-api'], $this->reader->asked);
    }

    #[Test]
    public function aFullPageMeansThatThereMayBeMore(): void
    {
        for ($number = PullRequestReader::MAX; $number > 0; --$number) {
            $this->reader->put($number);
        }

        self::assertTrue($this->list($this->fixture->member($this->organizationId, Role::Viewer), $this->project)->truncated);
    }

    #[Test]
    #[DataProvider('failures')]
    public function ifTheRepositoryCannotBeReadTheReasonIsShown(\DomainException $failure): void
    {
        $this->reader->failure = $failure;

        $view = $this->list($this->fixture->member($this->organizationId, Role::Viewer), $this->project);

        self::assertSame($failure->getMessage(), $view->error);
        self::assertSame([], $view->pullRequests);
    }

    /**
     * @return iterable<string, array{\DomainException}>
     */
    public static function failures(): iterable
    {
        yield 'límite de GitHub' => [RepositoryUnavailable::rateLimited()];
        yield 'repositorio privado o inexistente' => [RepositoryNotFound::create()];
    }

    #[Test]
    public function someoneOutsideTheOrganizationIsDeniedWithoutAskingGitHub(): void
    {
        try {
            $this->list($this->fixture->user(), $this->project);
            self::fail('Debía denegarse el acceso.');
        } catch (AccessDenied) {
            self::assertSame([], $this->reader->asked);
        }
    }

    #[Test]
    public function aProjectOfAnotherOrganizationDoesNotExist(): void
    {
        $this->expectException(ProjectNotFound::class);

        $this->list($this->fixture->member($this->organizationId, Role::Admin), $this->register($this->fixture->organization('otra')));
    }

    private function list(UserId $actor, Project $project): PullRequestListView
    {
        return (new ListPullRequestsHandler($this->fixture->access(), $this->projects, $this->reader))(
            new ListPullRequestsQuery($actor->value, $this->organizationId->value, $project->id()->value),
        );
    }

    private function register(OrganizationId $organizationId): Project
    {
        $project = Project::register(ProjectId::generate(), $organizationId, 'billing-api', 'https://github.com/acme/billing-api', new \DateTimeImmutable());
        $this->projects->save($project);

        return $project;
    }
}
