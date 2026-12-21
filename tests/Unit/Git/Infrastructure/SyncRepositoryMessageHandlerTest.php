<?php

declare(strict_types=1);

namespace App\Tests\Unit\Git\Infrastructure;

use App\Git\Application\SyncRepositoryHandler;
use App\Git\Domain\Branch;
use App\Git\Domain\BranchKind;
use App\Git\Domain\SyncStatus;
use App\Git\Infrastructure\Messaging\SyncRepositoryMessage;
use App\Git\Infrastructure\Messaging\SyncRepositoryMessageHandler;
use App\Identity\Domain\UserId;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectId;
use App\Tests\Support\FakeRepositoryReader;
use App\Tests\Support\FixedClock;
use App\Tests\Support\InMemoryProjectEventLog;
use App\Tests\Support\InMemoryProjectRepository;
use App\Tests\Support\InMemoryRepositorySnapshots;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SyncRepositoryMessageHandlerTest extends TestCase
{
    #[Test]
    public function theMessageRunsTheSyncAndLeavesASyncedSnapshot(): void
    {
        $organizationId = OrganizationId::generate();
        $projects = new InMemoryProjectRepository();
        $project = Project::register(ProjectId::generate(), $organizationId, 'API de pagos', 'https://github.com/acme/payments', new \DateTimeImmutable('2026-12-01T09:00:00+00:00'));
        $projects->save($project);
        $reader = new FakeRepositoryReader();
        $reader->branches = [new Branch('main', BranchKind::Main, 'a1')];
        $snapshots = new InMemoryRepositorySnapshots();
        $handler = new SyncRepositoryMessageHandler(
            new SyncRepositoryHandler($projects, $reader, $snapshots, new InMemoryProjectEventLog(), new FixedClock()),
        );

        $handler(new SyncRepositoryMessage($organizationId->value, $project->id()->value, UserId::generate()->value));

        $snapshot = $snapshots->ofProject($organizationId, $project->id()) ?? self::fail('No se guardó la foto.');
        self::assertSame(SyncStatus::Synced, $snapshot->status);
        self::assertCount(1, $snapshot->branches);
        self::assertSame('main', $snapshot->branches[0]->name);
    }
}
