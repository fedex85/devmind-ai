<?php

declare(strict_types=1);

namespace App\Tests\Unit\Incident\Application;

use App\Identity\Domain\UserId;
use App\Incident\Application\GetIncidentSummaryHandler;
use App\Incident\Application\GetIncidentSummaryQuery;
use App\Incident\Application\IncidentSummary;
use App\Incident\Domain\Fingerprint;
use App\Incident\Domain\Incident;
use App\Incident\Domain\IncidentId;
use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Project\Domain\ProjectId;
use App\Tests\Support\AccessFixture;
use App\Tests\Support\ErrorReports;
use App\Tests\Support\InMemoryIncidentRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class GetIncidentSummaryHandlerTest extends TestCase
{
    private AccessFixture $fixture;
    private InMemoryIncidentRepository $incidents;
    private OrganizationId $organizationId;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->incidents = new InMemoryIncidentRepository();
        $this->organizationId = $this->fixture->organization();
    }

    #[Test]
    public function countsOnlyTheOpenIncidentsAndShowsTheMostRepeated(): void
    {
        $rare = $this->incident('Rara', 1, 'critical');
        $common = $this->incident('Habitual', 40);
        $this->incident('Resuelta', 99, 'critical')->resolve(new \DateTimeImmutable());
        $this->incident('Ajena', 99, 'critical', $this->fixture->organization('otra'));

        $summary = $this->summary($this->fixture->member($this->organizationId, Role::Viewer));

        self::assertSame(2, $summary->open);
        self::assertSame(1, $summary->critical);
        self::assertSame([$common, $rare], $summary->mostRepeated);
    }

    #[Test]
    public function withoutIncidentsEverythingIsZero(): void
    {
        $summary = $this->summary($this->fixture->member($this->organizationId, Role::Viewer));

        self::assertSame(0, $summary->open);
        self::assertSame(0, $summary->critical);
        self::assertSame([], $summary->mostRepeated);
    }

    #[Test]
    public function onlyFiveIncidentsAreListed(): void
    {
        for ($i = 1; $i <= 6; ++$i) {
            $this->incident('Error '.str_repeat('a', $i), $i);
        }

        $summary = $this->summary($this->fixture->member($this->organizationId, Role::Viewer));

        self::assertSame(6, $summary->open);
        self::assertSame([6, 5, 4, 3, 2], array_map(static fn (Incident $i): int => $i->occurrences(), $summary->mostRepeated));
    }

    #[Test]
    public function someoneOutsideTheOrganizationIsDenied(): void
    {
        $this->expectException(AccessDenied::class);

        $this->summary($this->fixture->user());
    }

    private function summary(UserId $actor): IncidentSummary
    {
        return (new GetIncidentSummaryHandler($this->fixture->access(), $this->incidents))(
            new GetIncidentSummaryQuery($actor->value, $this->organizationId->value),
        );
    }

    private function incident(string $message, int $occurrences, string $level = 'error', ?OrganizationId $organizationId = null): Incident
    {
        $report = ErrorReports::at('2026-12-28T10:00:00+00:00', $level, $message);
        $incident = Incident::open(IncidentId::generate(), $organizationId ?? $this->organizationId, ProjectId::generate(), Fingerprint::ofReport($report), $report, $occurrences);
        $this->incidents->save($incident);

        return $incident;
    }
}
