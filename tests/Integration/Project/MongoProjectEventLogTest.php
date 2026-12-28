<?php

declare(strict_types=1);

namespace App\Tests\Integration\Project;

use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectEvent;
use App\Project\Domain\ProjectId;
use App\Project\Infrastructure\Persistence\Mongo\MongoProjectEventLog;
use App\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class MongoProjectEventLogTest extends IntegrationTestCase
{
    #[Test]
    public function recordsEventsAndReadsThemBackInOrder(): void
    {
        $log = new MongoProjectEventLog($this->documentManager);
        $organizationId = OrganizationId::generate();
        $projectId = ProjectId::generate();

        $log->record(new ProjectEvent($organizationId, $projectId, 'project.analyzed', ['score' => 80], new \DateTimeImmutable('2026-12-18T11:00:00+00:00')));
        $log->record(new ProjectEvent($organizationId, $projectId, ProjectEvent::REGISTERED, ['name' => 'API'], new \DateTimeImmutable('2026-12-18T10:00:00+00:00')));
        $this->documentManager->clear();

        $events = $log->forProject($organizationId, $projectId);

        self::assertCount(2, $events);
        self::assertSame(ProjectEvent::REGISTERED, $events[0]->type);
        self::assertSame('API', $events[0]->payload['name']);
        self::assertSame('project.analyzed', $events[1]->type);
        self::assertSame(80, $events[1]->payload['score']);
        self::assertTrue($events[0]->projectId->equals($projectId));
    }

    #[Test]
    public function recentForOrganizationReturnsTheNewestFirstWithinTheLimit(): void
    {
        $log = new MongoProjectEventLog($this->documentManager);
        $acme = OrganizationId::generate();
        $globex = OrganizationId::generate();

        $log->record(new ProjectEvent($acme, ProjectId::generate(), ProjectEvent::REGISTERED, ['n' => 1], new \DateTimeImmutable('2026-12-18T10:00:00+00:00')));
        $log->record(new ProjectEvent($acme, ProjectId::generate(), ProjectEvent::REGISTERED, ['n' => 3], new \DateTimeImmutable('2026-12-18T12:00:00+00:00')));
        $log->record(new ProjectEvent($acme, ProjectId::generate(), ProjectEvent::REGISTERED, ['n' => 2], new \DateTimeImmutable('2026-12-18T11:00:00+00:00')));
        $log->record(new ProjectEvent($globex, ProjectId::generate(), ProjectEvent::REGISTERED, ['n' => 99], new \DateTimeImmutable('2026-12-18T13:00:00+00:00')));
        $this->documentManager->clear();

        $recent = $log->recentForOrganization($acme, 2);

        self::assertCount(2, $recent);
        self::assertSame(3, $recent[0]->payload['n']);
        self::assertSame(2, $recent[1]->payload['n']);
        foreach ($recent as $event) {
            self::assertTrue($event->organizationId->equals($acme));
        }
    }

    #[Test]
    public function recentForOrganizationIsEmptyWithoutEventsOrWithANonPositiveLimit(): void
    {
        $log = new MongoProjectEventLog($this->documentManager);
        $organizationId = OrganizationId::generate();
        $log->record(new ProjectEvent($organizationId, ProjectId::generate(), ProjectEvent::REGISTERED, [], new \DateTimeImmutable()));
        $this->documentManager->clear();

        self::assertSame([], $log->recentForOrganization(OrganizationId::generate(), 10));
        self::assertSame([], $log->recentForOrganization($organizationId, 0));
    }

    #[Test]
    public function eventsAreIsolatedByOrganization(): void
    {
        $log = new MongoProjectEventLog($this->documentManager);
        $acme = OrganizationId::generate();
        $globex = OrganizationId::generate();
        $projectId = ProjectId::generate();

        $log->record(new ProjectEvent($acme, $projectId, ProjectEvent::REGISTERED, [], new \DateTimeImmutable()));
        $this->documentManager->clear();

        self::assertCount(1, $log->forProject($acme, $projectId));
        self::assertSame([], $log->forProject($globex, $projectId));
    }
}
