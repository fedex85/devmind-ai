<?php

declare(strict_types=1);

namespace App\Tests\Unit\Incident\Application;

use App\Identity\Domain\UserId;
use App\Incident\Application\RequestSuggestionCommand;
use App\Incident\Application\RequestSuggestionHandler;
use App\Incident\Application\RunSuggestionCommand;
use App\Incident\Application\RunSuggestionHandler;
use App\Incident\Domain\Fingerprint;
use App\Incident\Domain\Incident;
use App\Incident\Domain\IncidentId;
use App\Incident\Domain\IncidentNotFound;
use App\Incident\Domain\SolutionSuggestion;
use App\Incident\Domain\SuggestionNotQueued;
use App\Incident\Domain\SuggestionStatus;
use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Project\Domain\ProjectId;
use App\Shared\Domain\LanguageModelUnavailable;
use App\Tests\Support\AccessFixture;
use App\Tests\Support\ErrorReports;
use App\Tests\Support\FakeSolutionAdvisor;
use App\Tests\Support\FixedClock;
use App\Tests\Support\InMemoryErrorOccurrences;
use App\Tests\Support\InMemoryIncidentRepository;
use App\Tests\Support\InMemorySolutionSuggestions;
use App\Tests\Support\InMemorySuggestionQueue;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SuggestionHandlersTest extends TestCase
{
    private AccessFixture $fixture;
    private InMemoryIncidentRepository $incidents;
    private InMemoryErrorOccurrences $occurrences;
    private InMemorySolutionSuggestions $suggestions;
    private InMemorySuggestionQueue $queue;
    private FakeSolutionAdvisor $advisor;
    private OrganizationId $organizationId;
    private Incident $incident;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->incidents = new InMemoryIncidentRepository();
        $this->occurrences = new InMemoryErrorOccurrences();
        $this->suggestions = new InMemorySolutionSuggestions();
        $this->queue = new InMemorySuggestionQueue();
        $this->advisor = new FakeSolutionAdvisor();
        $this->organizationId = $this->fixture->organization();
        $this->incident = $this->incident('Pedido no encontrado');
    }

    #[Test]
    public function aDeveloperLeavesAPendingSuggestionAndQueuesItOnce(): void
    {
        $this->request(Role::Developer);
        $this->request(Role::Developer);

        self::assertSame(SuggestionStatus::Pending, $this->stored()->status);
        self::assertCount(1, $this->queue->queued);
        self::assertSame($this->incident->id()->value, $this->queue->queued[0]['incidentId']);
    }

    #[Test]
    public function aViewerCannotAskForASuggestion(): void
    {
        try {
            $this->request(Role::Viewer);
            self::fail('Un lector no debe poder pedir sugerencias.');
        } catch (AccessDenied) {
            self::assertSame([], $this->queue->queued);
        }
    }

    #[Test]
    public function anIncidentOfAnotherOrganizationDoesNotExist(): void
    {
        $other = $this->fixture->organization('otra');
        $this->expectException(IncidentNotFound::class);

        $this->requestAs($this->fixture->member($other, Role::Admin), $other);
    }

    #[Test]
    public function ifTheQueueIsDownTheSuggestionIsFailed(): void
    {
        $this->queue->failure = SuggestionNotQueued::create();

        $this->request(Role::Developer);

        self::assertSame(SuggestionStatus::Failed, $this->stored()->status);
    }

    #[Test]
    public function theAdvisorReceivesTheLatestErrorAndTheSimilarSolvedIncidents(): void
    {
        $latest = ErrorReports::at('2026-12-18T09:00:00+00:00', message: 'Pedido no encontrado');
        $this->occurrences->save($this->organizationId, $this->incident->projectId(), Fingerprint::fromHash($this->incident->fingerprint()), $latest);
        $solved = $this->incident('Otro pedido perdido');
        $solved->resolve(new \DateTimeImmutable(), 'Se validó el pedido.');
        $this->incident('Resuelto sin nota')->resolve(new \DateTimeImmutable());
        $this->incident('Sin resolver');
        $this->pending();

        $this->run_();

        self::assertCount(1, $this->advisor->asked);
        self::assertSame($latest, $this->advisor->asked[0]['latest']);
        self::assertSame([$solved], $this->advisor->asked[0]['similar']);
        $stored = $this->stored();
        self::assertSame(SuggestionStatus::Completed, $stored->status);
        self::assertSame('modelo-de-prueba', $stored->model);
        self::assertSame('No se valida el pedido.', $stored->suggestion?->probableCause);
        self::assertEquals([$solved->id()], $stored->similarIncidents);
    }

    #[Test]
    public function aRepeatedMessageDoesNotAskTheModelTwice(): void
    {
        $this->pending();

        $this->run_();
        $this->run_();

        self::assertCount(1, $this->advisor->asked);
    }

    #[Test]
    public function aShortRateLimitIsRetriedLater(): void
    {
        $this->pending();
        $this->advisor->failure = LanguageModelUnavailable::rateLimited(20);

        $this->run_();

        self::assertSame(SuggestionStatus::Pending, $this->stored()->status);
        self::assertSame([['incidentId' => $this->incident->id()->value, 'attempt' => 2, 'delaySeconds' => 20]], $this->queue->queued);
    }

    #[Test]
    public function theThirdAttemptOrALongWaitIsNotRetried(): void
    {
        foreach ([[3, 20], [1, 3600]] as [$attempt, $wait]) {
            $this->pending();
            $this->advisor->failure = LanguageModelUnavailable::rateLimited($wait);

            $this->run_($attempt);

            self::assertSame(SuggestionStatus::Failed, $this->stored()->status);
        }

        self::assertSame([], $this->queue->queued);
    }

    #[Test]
    public function anIncidentThatNoLongerExistsIsIgnored(): void
    {
        $this->handler()(new RunSuggestionCommand($this->organizationId->value, IncidentId::generate()->value, 1));

        self::assertSame([], $this->advisor->asked);
    }

    private function request(Role $role): void
    {
        $this->requestAs($this->fixture->member($this->organizationId, $role), $this->organizationId);
    }

    private function requestAs(UserId $actor, OrganizationId $organizationId): void
    {
        (new RequestSuggestionHandler($this->fixture->access(), $this->incidents, $this->suggestions, $this->queue, new FixedClock()))(
            new RequestSuggestionCommand($actor->value, $organizationId->value, $this->incident->id()->value),
        );
    }

    private function pending(): void
    {
        $this->suggestions->save(SolutionSuggestion::pending($this->organizationId, $this->incident->id(), (new FixedClock())->now()));
    }

    private function run_(int $attempt = 1): void
    {
        $this->handler()(new RunSuggestionCommand($this->organizationId->value, $this->incident->id()->value, $attempt));
    }

    private function handler(): RunSuggestionHandler
    {
        return new RunSuggestionHandler($this->incidents, $this->occurrences, $this->suggestions, $this->advisor, $this->queue, new FixedClock());
    }

    private function stored(): SolutionSuggestion
    {
        return $this->suggestions->ofIncident($this->organizationId, $this->incident->id()) ?? self::fail('No se guardó.');
    }

    private function incident(string $message): Incident
    {
        $report = ErrorReports::at('2026-12-18T09:00:00+00:00', message: $message);
        $incident = Incident::open(IncidentId::generate(), $this->organizationId, ProjectId::generate(), Fingerprint::ofReport($report), $report, 1);
        $this->incidents->save($incident);

        return $incident;
    }
}
