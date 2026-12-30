<?php

declare(strict_types=1);

namespace App\Tests\Unit\Incident\Application;

use App\Identity\Domain\UserId;
use App\Incident\Application\ResolveIncidentCommand;
use App\Incident\Application\ResolveIncidentHandler;
use App\Incident\Domain\Fingerprint;
use App\Incident\Domain\Incident;
use App\Incident\Domain\IncidentId;
use App\Incident\Domain\IncidentNotFound;
use App\Incident\Domain\IncidentStatus;
use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Project\Domain\ProjectId;
use App\Tests\Support\AccessFixture;
use App\Tests\Support\ErrorReports;
use App\Tests\Support\FixedClock;
use App\Tests\Support\InMemoryIncidentRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ResolveIncidentHandlerTest extends TestCase
{
    private AccessFixture $fixture;
    private InMemoryIncidentRepository $incidents;
    private OrganizationId $organizationId;
    private Incident $incident;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->incidents = new InMemoryIncidentRepository();
        $this->organizationId = $this->fixture->organization();
        $report = ErrorReports::at('2026-12-18T09:00:00+00:00');
        $this->incident = Incident::open(IncidentId::generate(), $this->organizationId, ProjectId::generate(), Fingerprint::ofReport($report), $report, 1);
        $this->incidents->save($this->incident);
    }

    #[Test]
    public function aDeveloperResolvesAnIncident(): void
    {
        $this->resolve($this->fixture->member($this->organizationId, Role::Developer), $this->organizationId);

        self::assertSame(IncidentStatus::Resolved, $this->incident->status());
        self::assertSame('Se validó el pedido.', $this->incident->resolution());
    }

    #[Test]
    public function aViewerCannotResolve(): void
    {
        $this->expectException(AccessDenied::class);

        $this->resolve($this->fixture->member($this->organizationId, Role::Viewer), $this->organizationId);
    }

    #[Test]
    public function anIncidentOfAnotherOrganizationDoesNotExist(): void
    {
        $other = $this->fixture->organization('otra');
        $this->expectException(IncidentNotFound::class);

        $this->resolve($this->fixture->member($other, Role::Admin), $other);
    }

    private function resolve(UserId $actor, OrganizationId $organizationId): void
    {
        (new ResolveIncidentHandler($this->fixture->access(), $this->incidents, new FixedClock()))(
            new ResolveIncidentCommand($actor->value, $organizationId->value, $this->incident->id()->value, 'Se validó el pedido.'),
        );
    }
}
