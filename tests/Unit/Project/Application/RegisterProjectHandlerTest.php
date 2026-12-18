<?php

declare(strict_types=1);

namespace App\Tests\Unit\Project\Application;

use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\Role;
use App\Project\Application\RegisterProjectCommand;
use App\Project\Application\RegisterProjectHandler;
use App\Project\Domain\ProjectAlreadyRegistered;
use App\Project\Domain\ProjectEvent;
use App\Tests\Support\AccessFixture;
use App\Tests\Support\FixedClock;
use App\Tests\Support\InMemoryProjectEventLog;
use App\Tests\Support\InMemoryProjectRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RegisterProjectHandlerTest extends TestCase
{
    private const URL = 'https://github.com/acme/payments.git';

    private AccessFixture $fixture;
    private InMemoryProjectRepository $projects;
    private InMemoryProjectEventLog $events;
    private RegisterProjectHandler $handler;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->projects = new InMemoryProjectRepository();
        $this->events = new InMemoryProjectEventLog();
        $this->handler = new RegisterProjectHandler($this->fixture->access(), $this->projects, $this->events, new FixedClock());
    }

    #[Test]
    public function aDeveloperRegistersTheProjectAndTheEventRecordsWhoDidIt(): void
    {
        $organizationId = $this->fixture->organization();
        $developer = $this->fixture->member($organizationId, Role::Developer);

        $projectId = ($this->handler)(new RegisterProjectCommand($developer->value, $organizationId->value, 'API de pagos', self::URL));

        $project = $this->projects->ofId($organizationId, $projectId) ?? self::fail('El proyecto no se guardó.');
        self::assertSame('API de pagos', $project->name());

        $events = $this->events->forProject($organizationId, $projectId);
        self::assertCount(1, $events);
        self::assertSame(ProjectEvent::REGISTERED, $events[0]->type);
        self::assertSame($developer->value, $events[0]->payload['registeredBy']);
    }

    #[Test]
    public function aViewerCannotRegisterProjects(): void
    {
        $organizationId = $this->fixture->organization();
        $viewer = $this->fixture->member($organizationId, Role::Viewer);

        try {
            ($this->handler)(new RegisterProjectCommand($viewer->value, $organizationId->value, 'API', self::URL));
            self::fail('Un lector no debe poder registrar proyectos.');
        } catch (AccessDenied) {
            self::assertSame([], $this->projects->ofOrganization($organizationId));
            self::assertSame([], $this->events->all());
        }
    }

    #[Test]
    public function aStrangerCannotRegisterProjects(): void
    {
        $organizationId = $this->fixture->organization();

        $this->expectException(AccessDenied::class);

        ($this->handler)(new RegisterProjectCommand($this->fixture->user()->value, $organizationId->value, 'API', self::URL));
    }

    #[Test]
    public function anAdminOfAnotherOrganizationCannotRegisterProjectsHere(): void
    {
        $acme = $this->fixture->organization('acme');
        $globex = $this->fixture->organization('globex');
        $adminOfAcme = $this->fixture->member($acme, Role::Admin);

        $this->expectException(AccessDenied::class);

        ($this->handler)(new RegisterProjectCommand($adminOfAcme->value, $globex->value, 'API', self::URL));
    }

    #[Test]
    public function rejectsADuplicatedNameInTheSameOrganization(): void
    {
        $organizationId = $this->fixture->organization();
        $admin = $this->fixture->member($organizationId, Role::Admin);
        ($this->handler)(new RegisterProjectCommand($admin->value, $organizationId->value, 'API', self::URL));

        $this->expectException(ProjectAlreadyRegistered::class);

        // Mismo nombre con espacios alrededor: se normaliza antes de comparar.
        ($this->handler)(new RegisterProjectCommand($admin->value, $organizationId->value, '  API ', self::URL));
    }

    #[Test]
    public function allowsTheSameNameInDifferentOrganizations(): void
    {
        $acme = $this->fixture->organization('acme');
        $globex = $this->fixture->organization('globex');
        $adminOfAcme = $this->fixture->member($acme, Role::Admin);
        $adminOfGlobex = $this->fixture->member($globex, Role::Admin);

        $first = ($this->handler)(new RegisterProjectCommand($adminOfAcme->value, $acme->value, 'API', self::URL));
        $second = ($this->handler)(new RegisterProjectCommand($adminOfGlobex->value, $globex->value, 'API', self::URL));

        self::assertFalse($first->equals($second));
    }

    #[Test]
    public function doesNotRecordAnEventWhenTheRegistrationFails(): void
    {
        $organizationId = $this->fixture->organization();
        $admin = $this->fixture->member($organizationId, Role::Admin);

        try {
            ($this->handler)(new RegisterProjectCommand($admin->value, $organizationId->value, 'API', 'http://inseguro.example/repo.git'));
            self::fail('Debía rechazar la URL no https.');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $this->events->all());
        }
    }
}
