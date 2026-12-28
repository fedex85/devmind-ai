<?php

declare(strict_types=1);

namespace App\Tests\Unit\Incident\Application;

use App\Incident\Application\RecordErrorCommand;
use App\Incident\Application\RecordErrorHandler;
use App\Incident\Domain\EventId;
use App\Incident\Domain\Incident;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectId;
use App\Tests\Support\FixedClock;
use App\Tests\Support\InMemoryErrorOccurrences;
use App\Tests\Support\InMemoryIncidentRepository;
use App\Tests\Support\InMemoryProjectRepository;
use App\Tests\Support\RecordingTransactionManager;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RecordErrorHandlerTest extends TestCase
{
    private InMemoryProjectRepository $projects;
    private InMemoryIncidentRepository $incidents;
    private InMemoryErrorOccurrences $occurrences;
    private RecordErrorHandler $handler;
    private Project $project;

    protected function setUp(): void
    {
        $this->projects = new InMemoryProjectRepository();
        $this->incidents = new InMemoryIncidentRepository();
        $this->occurrences = new InMemoryErrorOccurrences();
        // FixedClock: 2026-12-18T10:00:00+00:00.
        $this->handler = new RecordErrorHandler($this->projects, $this->incidents, $this->occurrences, new RecordingTransactionManager(), new FixedClock());
        $this->project = $this->project();
    }

    #[Test]
    public function equalErrorsAreGroupedInOneIncident(): void
    {
        $this->record('Pedido 42 no encontrado');
        $this->record('Pedido 43 no encontrado');
        $this->record('Sin conexión');

        self::assertCount(2, $this->incidents->incidents);
        self::assertSame([2, 1], array_values(array_map(static fn (Incident $i): int => $i->occurrences(), $this->incidents->incidents)));
    }

    #[Test]
    public function theSameEventReceivedTwiceCountsOnce(): void
    {
        $event = EventId::generate()->value;

        $this->record('Falla', $event);
        $this->record('Falla', $event);

        self::assertSame(1, $this->onlyIncident()->occurrences());
    }

    #[Test]
    public function aRetryAfterADatabaseFailureLeavesTheRightCount(): void
    {
        $event = EventId::generate()->value;
        $this->incidents->failure = new \RuntimeException('PostgreSQL caído');
        try {
            $this->record('Falla', $event);
            self::fail('El fallo debe propagarse para que el worker reintente.');
        } catch (\RuntimeException) {
            $this->incidents->failure = null;
        }

        $this->record('Falla', $event);

        self::assertSame(1, $this->onlyIncident()->occurrences());
    }

    #[Test]
    public function theSameErrorInAnotherProjectIsAnotherIncident(): void
    {
        $this->record('Falla');
        $this->record('Falla', project: $this->project());

        self::assertCount(2, $this->incidents->incidents);
    }

    #[Test]
    public function aMomentInTheFutureIsReplacedByNow(): void
    {
        $this->record('Falla', occurredAt: '2030-01-01T00:00:00+00:00');

        self::assertEquals(new \DateTimeImmutable('2026-12-18T10:00:00+00:00'), $this->onlyIncident()->lastSeenAt());
    }

    #[Test]
    public function anUnknownProjectIsIgnored(): void
    {
        ($this->handler)(new RecordErrorCommand(OrganizationId::generate()->value, $this->project->id()->value, EventId::generate()->value, 'error', 'App\E', 'Falla', null, null, '', 'prod', '2026-12-18T09:00:00+00:00'));

        self::assertSame([], $this->incidents->incidents);
    }

    private function record(string $message, ?string $eventId = null, ?Project $project = null, string $occurredAt = '2026-12-18T09:00:00+00:00'): void
    {
        $project ??= $this->project;

        ($this->handler)(new RecordErrorCommand(
            $project->organizationId()->value,
            $project->id()->value,
            $eventId ?? EventId::generate()->value,
            'error',
            'App\E',
            $message,
            'src/A.php',
            10,
            '#0 {main}',
            'prod',
            $occurredAt,
        ));
    }

    private function onlyIncident(): Incident
    {
        self::assertCount(1, $this->incidents->incidents);

        return array_values($this->incidents->incidents)[0];
    }

    private function project(): Project
    {
        $project = Project::register(ProjectId::generate(), OrganizationId::generate(), 'billing-api', 'https://github.com/acme/billing-api', new \DateTimeImmutable());
        $this->projects->save($project);

        return $project;
    }
}
