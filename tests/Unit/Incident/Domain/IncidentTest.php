<?php

declare(strict_types=1);

namespace App\Tests\Unit\Incident\Domain;

use App\Incident\Domain\Fingerprint;
use App\Incident\Domain\Incident;
use App\Incident\Domain\IncidentId;
use App\Incident\Domain\IncidentStatus;
use App\Incident\Domain\Severity;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use App\Tests\Support\ErrorReports;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class IncidentTest extends TestCase
{
    #[Test]
    public function theFirstErrorOpensTheIncident(): void
    {
        $incident = $this->incident();

        self::assertSame(IncidentStatus::Open, $incident->status());
        self::assertSame(Severity::High, $incident->severity());
        self::assertSame(1, $incident->occurrences());
        self::assertSame('App\OrderNotFound', $incident->exceptionClass());
        self::assertEquals($incident->firstSeenAt(), $incident->lastSeenAt());
    }

    #[Test]
    public function anotherOccurrenceUpdatesTheCountTheDatesAndTheMessage(): void
    {
        $incident = $this->incident();

        $incident->registerOccurrence(ErrorReports::at('2026-12-28T12:00:00+00:00', message: 'Pedido 99 no encontrado'), 2);
        // Un error anterior que llega tarde no cambia el último visto, pero sí el primero.
        $incident->registerOccurrence(ErrorReports::at('2026-12-28T08:00:00+00:00'), 3);

        self::assertSame(3, $incident->occurrences());
        self::assertSame('Pedido 99 no encontrado', $incident->message());
        self::assertEquals(new \DateTimeImmutable('2026-12-28T08:00:00+00:00'), $incident->firstSeenAt());
        self::assertEquals(new \DateTimeImmutable('2026-12-28T12:00:00+00:00'), $incident->lastSeenAt());
    }

    #[Test]
    public function theSeverityCanRiseButNeverDropsByItself(): void
    {
        $incident = $this->incident();

        $incident->registerOccurrence(ErrorReports::at('2026-12-28T11:00:00+00:00', 'critical'), 2);
        $incident->registerOccurrence(ErrorReports::at('2026-12-28T12:00:00+00:00', 'warning'), 3);

        self::assertSame(Severity::Critical, $incident->severity());
    }

    #[Test]
    public function aResolvedIncidentReopensOnlyIfTheErrorHappensLater(): void
    {
        $incident = $this->incident();
        $incident->resolve(new \DateTimeImmutable('2026-12-28T12:00:00+00:00'));
        self::assertSame(IncidentStatus::Resolved, $incident->status());

        $incident->registerOccurrence(ErrorReports::at('2026-12-28T11:59:00+00:00'), 2);
        self::assertSame(IncidentStatus::Resolved, $incident->status());

        $incident->registerOccurrence(ErrorReports::at('2026-12-28T12:01:00+00:00'), 3);
        self::assertSame(IncidentStatus::Open, $incident->status());
        self::assertNull($incident->resolvedAt());
    }

    #[Test]
    public function resolvingTwiceKeepsTheFirstMoment(): void
    {
        $incident = $this->incident();
        $first = new \DateTimeImmutable('2026-12-28T12:00:00+00:00');

        $incident->resolve($first);
        $incident->resolve($first->modify('+1 hour'));

        self::assertEquals($first, $incident->resolvedAt());
    }

    #[Test]
    public function theResolutionNoteIsCleanedAndSurvivesAReopening(): void
    {
        $incident = $this->incident();

        $incident->resolve(new \DateTimeImmutable('2026-12-28T12:00:00+00:00'), "  Se cambió password=hunter2\0 ".str_repeat('a', 2000));

        self::assertStringStartsWith('Se cambió password=[oculto]', (string) $incident->resolution());
        self::assertSame(1000, mb_strlen((string) $incident->resolution()));

        $incident->registerOccurrence(ErrorReports::at('2026-12-28T13:00:00+00:00'), 2);
        self::assertSame(IncidentStatus::Open, $incident->status());
        self::assertNotNull($incident->resolution());

        // Resolverla otra vez sin nota no borra la que había.
        $incident->resolve(new \DateTimeImmutable('2026-12-28T14:00:00+00:00'), '   ');
        self::assertNotNull($incident->resolution());
    }

    private function incident(): Incident
    {
        $report = ErrorReports::at('2026-12-28T10:00:00+00:00');

        return Incident::open(IncidentId::generate(), OrganizationId::generate(), ProjectId::generate(), Fingerprint::ofReport($report), $report, 1);
    }
}
