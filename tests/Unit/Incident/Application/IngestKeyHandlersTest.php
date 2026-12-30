<?php

declare(strict_types=1);

namespace App\Tests\Unit\Incident\Application;

use App\Identity\Domain\UserId;
use App\Incident\Application\IssueIngestKeyCommand;
use App\Incident\Application\IssueIngestKeyHandler;
use App\Incident\Application\RevokeIngestKeyCommand;
use App\Incident\Application\RevokeIngestKeyHandler;
use App\Incident\Domain\IngestKeySecret;
use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectId;
use App\Project\Domain\ProjectNotFound;
use App\Tests\Support\AccessFixture;
use App\Tests\Support\FixedClock;
use App\Tests\Support\InMemoryIngestKeyRepository;
use App\Tests\Support\InMemoryProjectRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class IngestKeyHandlersTest extends TestCase
{
    private AccessFixture $fixture;
    private InMemoryProjectRepository $projects;
    private InMemoryIngestKeyRepository $keys;
    private OrganizationId $organizationId;
    private Project $project;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->projects = new InMemoryProjectRepository();
        $this->keys = new InMemoryIngestKeyRepository();
        $this->organizationId = $this->fixture->organization();
        $this->project = Project::register(ProjectId::generate(), $this->organizationId, 'billing-api', 'https://github.com/acme/billing-api', new \DateTimeImmutable());
        $this->projects->save($this->project);
    }

    #[Test]
    public function anAdminIssuesAKeyThatIdentifiesTheProject(): void
    {
        $secret = $this->issue($this->fixture->member($this->organizationId, Role::Admin));

        $key = $this->keys->ofSecret(IngestKeySecret::fromString($secret)) ?? self::fail('La clave no se reconoce.');
        self::assertTrue($key->projectId()->equals($this->project->id()));
        self::assertTrue($key->organizationId()->equals($this->organizationId));
        self::assertSame(substr($secret, -4), $key->hint());
    }

    #[Test]
    public function issuingAgainReplacesThePreviousKey(): void
    {
        $admin = $this->fixture->member($this->organizationId, Role::Admin);
        $first = $this->issue($admin);
        $second = $this->issue($admin);

        self::assertNull($this->keys->ofSecret(IngestKeySecret::fromString($first)));
        self::assertNotNull($this->keys->ofSecret(IngestKeySecret::fromString($second)));
    }

    #[Test]
    public function aRevokedKeyIsNoLongerRecognized(): void
    {
        $admin = $this->fixture->member($this->organizationId, Role::Admin);
        $secret = $this->issue($admin);

        $this->revoke($admin);
        // Revocar otra vez no es un error.
        $this->revoke($admin);

        self::assertNull($this->keys->ofSecret(IngestKeySecret::fromString($secret)));
    }

    #[Test]
    public function aDeveloperCannotIssueKeys(): void
    {
        $this->expectException(AccessDenied::class);

        $this->issue($this->fixture->member($this->organizationId, Role::Developer));
    }

    #[Test]
    public function aDeveloperCannotRevokeKeys(): void
    {
        $this->expectException(AccessDenied::class);

        $this->revoke($this->fixture->member($this->organizationId, Role::Developer));
    }

    #[Test]
    public function aProjectOfAnotherOrganizationDoesNotExist(): void
    {
        $other = $this->fixture->organization('otra');
        $this->expectException(ProjectNotFound::class);

        $this->issue($this->fixture->member($other, Role::Admin), $other);
    }

    private function issue(UserId $actor, ?OrganizationId $organizationId = null): string
    {
        return (new IssueIngestKeyHandler($this->fixture->access(), $this->projects, $this->keys, new FixedClock()))(
            new IssueIngestKeyCommand($actor->value, ($organizationId ?? $this->organizationId)->value, $this->project->id()->value),
        );
    }

    private function revoke(UserId $actor): void
    {
        (new RevokeIngestKeyHandler($this->fixture->access(), $this->projects, $this->keys))(
            new RevokeIngestKeyCommand($actor->value, $this->organizationId->value, $this->project->id()->value),
        );
    }
}
