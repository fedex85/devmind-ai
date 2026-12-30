<?php

declare(strict_types=1);

namespace App\Tests\Unit\Incident\Application;

use App\Identity\Domain\UserId;
use App\Incident\Application\GetIncidentHandler;
use App\Incident\Application\GetIncidentQuery;
use App\Incident\Application\IncidentDetailView;
use App\Incident\Application\IncidentListView;
use App\Incident\Application\ListIncidentsHandler;
use App\Incident\Application\ListIncidentsQuery;
use App\Incident\Domain\ErrorReport;
use App\Incident\Domain\Fingerprint;
use App\Incident\Domain\Incident;
use App\Incident\Domain\IncidentId;
use App\Incident\Domain\IncidentNotFound;
use App\Incident\Domain\IncidentStatus;
use App\Incident\Domain\SolutionSuggestion;
use App\Incident\Domain\Suggestion;
use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectId;
use App\Tests\Support\AccessFixture;
use App\Tests\Support\ErrorReports;
use App\Tests\Support\FixedClock;
use App\Tests\Support\InMemoryErrorOccurrences;
use App\Tests\Support\InMemoryIncidentRepository;
use App\Tests\Support\InMemoryProjectRepository;
use App\Tests\Support\InMemorySolutionSuggestions;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class IncidentQueriesTest extends TestCase
{
    private AccessFixture $fixture;
    private InMemoryProjectRepository $projects;
    private InMemoryIncidentRepository $incidents;
    private InMemoryErrorOccurrences $occurrences;
    private InMemorySolutionSuggestions $suggestions;
    private OrganizationId $organizationId;
    private Project $billing;
    private Project $worker;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->projects = new InMemoryProjectRepository();
        $this->incidents = new InMemoryIncidentRepository();
        $this->occurrences = new InMemoryErrorOccurrences();
        $this->suggestions = new InMemorySolutionSuggestions();
        $this->organizationId = $this->fixture->organization();
        $this->billing = $this->project('billing-api');
        $this->worker = $this->project('worker');
    }

    #[Test]
    public function openIncidentsComeFirstAndThenTheMostRecent(): void
    {
        $old = $this->incident($this->billing, ErrorReports::at('2026-12-28T08:00:00+00:00', message: 'Antigua'));
        $resolved = $this->incident($this->billing, ErrorReports::at('2026-12-28T12:00:00+00:00', message: 'Resuelta'));
        $resolved->resolve(new \DateTimeImmutable('2026-12-28T13:00:00+00:00'));
        $recent = $this->incident($this->worker, ErrorReports::at('2026-12-28T10:00:00+00:00', message: 'Reciente'));

        $view = $this->list();

        self::assertSame([$recent, $old, $resolved], $view->incidents);
        self::assertFalse($view->truncated);
        self::assertSame(['billing-api', 'worker'], array_map(static fn (Project $p): string => $p->name(), array_values($view->projects)));
        self::assertSame('worker', $view->projects[$recent->projectId()->value]->name());
    }

    #[Test]
    public function theListCanBeFilteredByStatusAndProject(): void
    {
        $open = $this->incident($this->billing, ErrorReports::at('2026-12-28T08:00:00+00:00', message: 'Una'));
        $resolved = $this->incident($this->worker, ErrorReports::at('2026-12-28T09:00:00+00:00', message: 'Otra'));
        $resolved->resolve(new \DateTimeImmutable());

        self::assertSame([$open], $this->list(status: 'open')->incidents);
        self::assertSame([$resolved], $this->list(status: 'resolved')->incidents);
        self::assertSame([$resolved], $this->list(projectId: $this->worker->id()->value)->incidents);
        self::assertSame([], $this->list(status: 'open', projectId: $this->worker->id()->value)->incidents);

        $view = $this->list(status: 'open', projectId: $this->billing->id()->value);
        self::assertSame(IncidentStatus::Open, $view->status);
        self::assertTrue($view->projectId?->equals($this->billing->id()));
    }

    #[Test]
    public function aFilterThatMakesNoSenseIsIgnored(): void
    {
        $this->incident($this->billing, ErrorReports::at('2026-12-28T08:00:00+00:00'));

        $view = $this->list(status: 'inventado', projectId: 'no-es-un-uuid');

        self::assertCount(1, $view->incidents);
        self::assertNull($view->status);
        self::assertNull($view->projectId);
        // Un proyecto que no es de la organización tampoco es un filtro válido.
        self::assertNull($this->list(projectId: ProjectId::generate()->value)->projectId);
    }

    #[Test]
    public function aVeryLongListIsCutAndSaysSo(): void
    {
        for ($i = 0; $i < ListIncidentsHandler::LIMIT + 1; ++$i) {
            $this->incident($this->billing, ErrorReports::at('2026-12-28T08:00:00+00:00', message: 'Error '.str_repeat('a', $i + 1)));
        }

        $view = $this->list();

        self::assertCount(ListIncidentsHandler::LIMIT, $view->incidents);
        self::assertTrue($view->truncated);
    }

    #[Test]
    public function theDetailShowsTheLatestOccurrences(): void
    {
        $first = ErrorReports::at('2026-12-28T08:00:00+00:00');
        $second = ErrorReports::at('2026-12-28T09:00:00+00:00');
        $incident = $this->incident($this->billing, $first);
        foreach ([$first, $second] as $report) {
            $this->occurrences->save($this->organizationId, $this->billing->id(), Fingerprint::ofReport($report), $report);
        }

        $view = $this->detail($this->fixture->member($this->organizationId, Role::Viewer), $this->organizationId, $incident->id());

        self::assertSame($incident, $view->incident);
        self::assertSame('billing-api', $view->project?->name());
        self::assertSame([$second, $first], $view->occurrences);
        self::assertNull($view->suggestion);
        self::assertFalse($view->suggestionInProgress);
    }

    #[Test]
    public function theDetailShowsTheSuggestionAndTheIncidentsItWasBasedOn(): void
    {
        $incident = $this->incident($this->billing, ErrorReports::at('2026-12-28T08:00:00+00:00'));
        $solved = $this->incident($this->worker, ErrorReports::at('2026-12-27T08:00:00+00:00', message: 'Parecida'));
        $now = (new FixedClock())->now();
        $viewer = $this->fixture->member($this->organizationId, Role::Viewer);
        $pending = SolutionSuggestion::pending($this->organizationId, $incident->id(), $now);
        $this->suggestions->save($pending);
        self::assertTrue($this->detail($viewer, $this->organizationId, $incident->id())->suggestionInProgress);

        // Una incidencia citada que ya no existe simplemente no aparece.
        $completed = $pending->completed('modelo', new Suggestion('Causa', ['Paso']), [$solved->id(), IncidentId::generate()], $now);
        $this->suggestions->save($completed);

        $view = $this->detail($viewer, $this->organizationId, $incident->id());
        self::assertSame($completed, $view->suggestion);
        self::assertSame([$solved], $view->similarIncidents);
    }

    #[Test]
    public function anIncidentOfAnotherOrganizationDoesNotExist(): void
    {
        $incident = $this->incident($this->billing, ErrorReports::at('2026-12-28T08:00:00+00:00'));
        $other = $this->fixture->organization('otra');
        $admin = $this->fixture->member($other, Role::Admin);

        self::assertSame([], $this->list($admin, $other)->incidents);
        $this->expectException(IncidentNotFound::class);

        $this->detail($admin, $other, $incident->id());
    }

    #[Test]
    public function someoneOutsideTheOrganizationCannotList(): void
    {
        $this->expectException(AccessDenied::class);

        $this->list($this->fixture->user());
    }

    #[Test]
    public function someoneOutsideTheOrganizationCannotSeeTheDetail(): void
    {
        $this->expectException(AccessDenied::class);

        $this->detail($this->fixture->user(), $this->organizationId, IncidentId::generate());
    }

    private function list(?UserId $actor = null, ?OrganizationId $organizationId = null, ?string $status = null, ?string $projectId = null): IncidentListView
    {
        $actor ??= $this->fixture->member($this->organizationId, Role::Viewer);

        return (new ListIncidentsHandler($this->fixture->access(), $this->projects, $this->incidents))(
            new ListIncidentsQuery($actor->value, ($organizationId ?? $this->organizationId)->value, $status, $projectId),
        );
    }

    private function detail(UserId $actor, OrganizationId $organizationId, IncidentId $id): IncidentDetailView
    {
        return (new GetIncidentHandler($this->fixture->access(), $this->projects, $this->incidents, $this->occurrences, $this->suggestions, new FixedClock()))(
            new GetIncidentQuery($actor->value, $organizationId->value, $id->value),
        );
    }

    private function project(string $name): Project
    {
        $project = Project::register(ProjectId::generate(), $this->organizationId, $name, 'https://github.com/acme/'.$name, new \DateTimeImmutable());
        $this->projects->save($project);

        return $project;
    }

    private function incident(Project $project, ErrorReport $report): Incident
    {
        $incident = Incident::open(IncidentId::generate(), $this->organizationId, $project->id(), Fingerprint::ofReport($report), $report, 1);
        $this->incidents->save($incident);

        return $incident;
    }
}
