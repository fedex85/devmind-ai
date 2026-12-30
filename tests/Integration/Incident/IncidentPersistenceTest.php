<?php

declare(strict_types=1);

namespace App\Tests\Integration\Incident;

use App\Incident\Domain\ErrorReport;
use App\Incident\Domain\Fingerprint;
use App\Incident\Domain\Incident;
use App\Incident\Domain\IncidentAlreadyExists;
use App\Incident\Domain\IncidentId;
use App\Incident\Domain\IncidentStatus;
use App\Incident\Domain\Severity;
use App\Incident\Infrastructure\Persistence\Doctrine\DoctrineIncidentRepository;
use App\Incident\Infrastructure\Persistence\Mongo\Document\ErrorOccurrenceDocument;
use App\Incident\Infrastructure\Persistence\Mongo\MongoErrorOccurrences;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use App\Tests\Support\ErrorReports;
use App\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class IncidentPersistenceTest extends IntegrationTestCase
{
    private OrganizationId $organizationId;
    private ProjectId $projectId;
    private ErrorReport $report;

    protected function setUp(): void
    {
        parent::setUp();

        $this->documentManager->getDocumentCollection(ErrorOccurrenceDocument::class)->deleteMany([]);
        $this->organizationId = OrganizationId::generate();
        $this->projectId = ProjectId::generate();
        $this->report = ErrorReports::at('2026-12-28T10:00:00+00:00');
    }

    #[Test]
    public function savesAndRecoversAnIncidentOnlyInsideItsOrganization(): void
    {
        $repository = new DoctrineIncidentRepository($this->entityManager);
        $incident = $this->incident();
        $incident->resolve(new \DateTimeImmutable('2026-12-28T12:00:00+00:00'));
        $repository->save($incident);
        $this->entityManager->clear();

        $found = $repository->ofId($this->organizationId, $incident->id()) ?? self::fail('No se encontró.');
        self::assertSame(IncidentStatus::Resolved, $found->status());
        self::assertSame(Severity::High, $found->severity());
        self::assertSame(12, $found->line());
        self::assertEquals(new \DateTimeImmutable('2026-12-28T12:00:00+00:00'), $found->resolvedAt());
        self::assertNull($repository->ofId(OrganizationId::generate(), $incident->id()));
    }

    #[Test]
    public function findsTheIncidentToUpdateByItsFingerprint(): void
    {
        $repository = new DoctrineIncidentRepository($this->entityManager);
        $repository->save($this->incident());
        $this->entityManager->clear();
        $fingerprint = Fingerprint::ofReport($this->report);

        $this->entityManager->wrapInTransaction(function () use ($repository, $fingerprint): void {
            self::assertNotNull($repository->lockByFingerprint($this->organizationId, $this->projectId, $fingerprint));
            self::assertNull($repository->lockByFingerprint($this->organizationId, ProjectId::generate(), $fingerprint));
            self::assertNull($repository->lockByFingerprint(OrganizationId::generate(), $this->projectId, $fingerprint));
        });
    }

    #[Test]
    public function listsTheOpenIncidentsFirstAndThenByLastOccurrence(): void
    {
        $repository = new DoctrineIncidentRepository($this->entityManager);
        $save = function (string $occurredAt, string $message, ?ProjectId $projectId = null, bool $resolved = false) use ($repository): string {
            $report = ErrorReports::at($occurredAt, message: $message);
            $incident = Incident::open(IncidentId::generate(), $this->organizationId, $projectId ?? $this->projectId, Fingerprint::ofReport($report), $report, 1);
            if ($resolved) {
                $incident->resolve(new \DateTimeImmutable('2026-12-29T10:00:00+00:00'));
            }
            $repository->save($incident);

            return $incident->id()->value;
        };
        $otherProject = ProjectId::generate();
        $old = $save('2026-12-28T08:00:00+00:00', 'Antigua');
        $resolved = $save('2026-12-28T12:00:00+00:00', 'Resuelta', resolved: true);
        $recent = $save('2026-12-28T10:00:00+00:00', 'Reciente', $otherProject);
        $this->entityManager->clear();
        $ids = fn (?IncidentStatus $status = null, ?ProjectId $projectId = null, int $limit = 10): array => array_map(
            static fn (Incident $incident): string => $incident->id()->value,
            $repository->ofOrganization($this->organizationId, $status, $projectId, $limit),
        );

        self::assertSame([$recent, $old, $resolved], $ids());
        self::assertSame([$recent], $ids(limit: 1));
        self::assertSame([$resolved], $ids(IncidentStatus::Resolved));
        self::assertSame([$recent], $ids(projectId: $otherProject));
        self::assertSame([], $repository->ofOrganization(OrganizationId::generate(), null, null, 10));
    }

    #[Test]
    public function findsTheSolvedIncidentsOfTheSameKindThatExplainHow(): void
    {
        $repository = new DoctrineIncidentRepository($this->entityManager);
        $save = function (string $message, ?string $resolution, bool $resolved = true, ?OrganizationId $organizationId = null) use ($repository): Incident {
            $report = ErrorReports::at('2026-12-28T10:00:00+00:00', message: $message);
            $incident = Incident::open(IncidentId::generate(), $organizationId ?? $this->organizationId, $this->projectId, Fingerprint::ofReport($report), $report, 1);
            if ($resolved) {
                $incident->resolve(new \DateTimeImmutable('2026-12-28T12:00:00+00:00'), $resolution);
            }
            $repository->save($incident);

            return $incident;
        };
        $incident = $save('La que se investiga', 'Su propia nota no cuenta');
        $solved = $save('Con nota', 'Se añadió una validación.');
        $save('Sin nota', null);
        $save('Abierta', null, resolved: false);
        $save('De otra organización', 'Secreto ajeno', organizationId: OrganizationId::generate());

        $found = $repository->solvedLike($incident, 3);

        self::assertCount(1, $found);
        self::assertTrue($found[0]->id()->equals($solved->id()));
        self::assertSame('Se añadió una validación.', $found[0]->resolution());
        self::assertSame([], $repository->solvedLike($incident, 0));
    }

    #[Test]
    public function summarizesTheOpenIncidentsOfAnOrganization(): void
    {
        $repository = new DoctrineIncidentRepository($this->entityManager);
        self::assertSame([], $repository->openBySeverity($this->organizationId));
        $save = function (string $message, string $level, int $occurrences, bool $resolved = false, ?OrganizationId $organizationId = null) use ($repository): string {
            $report = ErrorReports::at('2026-12-28T10:00:00+00:00', $level, $message);
            $incident = Incident::open(IncidentId::generate(), $organizationId ?? $this->organizationId, $this->projectId, Fingerprint::ofReport($report), $report, $occurrences);
            if ($resolved) {
                $incident->resolve(new \DateTimeImmutable('2026-12-28T12:00:00+00:00'));
            }
            $repository->save($incident);

            return $incident->id()->value;
        };
        $few = $save('Pocas', 'critical', 2);
        $many = $save('Muchas', 'error', 40);
        $save('Alguna', 'error', 1);
        $save('Resuelta', 'critical', 99, resolved: true);
        $save('Ajena', 'critical', 99, organizationId: OrganizationId::generate());

        $counts = $repository->openBySeverity($this->organizationId);
        ksort($counts);
        self::assertSame(['critical' => 1, 'high' => 2], $counts);
        self::assertSame([$many, $few], array_map(
            static fn (Incident $incident): string => $incident->id()->value,
            $repository->mostRepeatedOpen($this->organizationId, 2),
        ));
    }

    #[Test]
    public function twoEqualIncidentsAtOnceAreReportedAsADomainError(): void
    {
        $repository = new DoctrineIncidentRepository($this->entityManager);
        $repository->save($this->incident());
        $this->expectException(IncidentAlreadyExists::class);

        $repository->save($this->incident());
    }

    #[Test]
    public function anOccurrenceSavedTwiceIsCountedOnce(): void
    {
        $occurrences = new MongoErrorOccurrences($this->documentManager);
        $fingerprint = Fingerprint::ofReport($this->report);

        $occurrences->save($this->organizationId, $this->projectId, $fingerprint, $this->report);
        $occurrences->save($this->organizationId, $this->projectId, $fingerprint, $this->report);
        $this->documentManager->clear();

        self::assertSame(1, $occurrences->count($this->organizationId, $this->projectId, $fingerprint));
        self::assertEquals([$this->report], $occurrences->latest($this->organizationId, $this->projectId, $fingerprint, 10));
        self::assertSame(0, $occurrences->count(OrganizationId::generate(), $this->projectId, $fingerprint));
    }

    #[Test]
    public function theLatestOccurrencesComeFirst(): void
    {
        $occurrences = new MongoErrorOccurrences($this->documentManager);
        $fingerprint = Fingerprint::ofReport($this->report);
        $newer = ErrorReports::at('2026-12-28T11:00:00+00:00');
        foreach ([$this->report, $newer] as $report) {
            $occurrences->save($this->organizationId, $this->projectId, $fingerprint, $report);
        }

        self::assertEquals([$newer], $occurrences->latest($this->organizationId, $this->projectId, $fingerprint, 1));
        self::assertSame([], $occurrences->latest($this->organizationId, $this->projectId, $fingerprint, 0));
    }

    private function incident(): Incident
    {
        return Incident::open(IncidentId::generate(), $this->organizationId, $this->projectId, Fingerprint::ofReport($this->report), $this->report, 1);
    }
}
