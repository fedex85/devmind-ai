<?php

declare(strict_types=1);

namespace App\Tests\Unit\Project\Application;

use App\Organization\Domain\Organization;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\OrganizationNotFound;
use App\Project\Application\RegisterProjectCommand;
use App\Project\Application\RegisterProjectHandler;
use App\Project\Domain\ProjectAlreadyRegistered;
use App\Project\Domain\ProjectEvent;
use App\Tests\Support\FixedClock;
use App\Tests\Support\InMemoryOrganizationRepository;
use App\Tests\Support\InMemoryProjectEventLog;
use App\Tests\Support\InMemoryProjectRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RegisterProjectHandlerTest extends TestCase
{
    private const URL = 'https://github.com/acme/payments.git';

    private InMemoryOrganizationRepository $organizations;
    private InMemoryProjectRepository $projects;
    private InMemoryProjectEventLog $events;
    private RegisterProjectHandler $handler;

    protected function setUp(): void
    {
        $this->organizations = new InMemoryOrganizationRepository();
        $this->projects = new InMemoryProjectRepository();
        $this->events = new InMemoryProjectEventLog();
        $this->handler = new RegisterProjectHandler($this->organizations, $this->projects, $this->events, new FixedClock());
    }

    #[Test]
    public function registersTheProjectAndRecordsAnEvent(): void
    {
        $organizationId = $this->givenAnOrganization('acme');

        $projectId = ($this->handler)(new RegisterProjectCommand($organizationId->value, 'API de pagos', self::URL));

        $project = $this->projects->ofId($organizationId, $projectId) ?? self::fail('El proyecto no se guardó.');
        self::assertSame('API de pagos', $project->name());

        $events = $this->events->forProject($organizationId, $projectId);
        self::assertCount(1, $events);
        self::assertSame(ProjectEvent::REGISTERED, $events[0]->type);
        self::assertSame('API de pagos', $events[0]->payload['name']);
    }

    #[Test]
    public function failsWhenTheOrganizationDoesNotExist(): void
    {
        $this->expectException(OrganizationNotFound::class);

        ($this->handler)(new RegisterProjectCommand(OrganizationId::generate()->value, 'API', self::URL));
    }

    #[Test]
    public function rejectsADuplicatedNameInTheSameOrganization(): void
    {
        $organizationId = $this->givenAnOrganization('acme');
        ($this->handler)(new RegisterProjectCommand($organizationId->value, 'API', self::URL));

        $this->expectException(ProjectAlreadyRegistered::class);

        // Mismo nombre con espacios alrededor: se normaliza antes de comparar.
        ($this->handler)(new RegisterProjectCommand($organizationId->value, '  API ', self::URL));
    }

    #[Test]
    public function allowsTheSameNameInDifferentOrganizations(): void
    {
        $first = $this->givenAnOrganization('acme');
        $second = $this->givenAnOrganization('globex');

        $firstProject = ($this->handler)(new RegisterProjectCommand($first->value, 'API', self::URL));
        $secondProject = ($this->handler)(new RegisterProjectCommand($second->value, 'API', self::URL));

        self::assertFalse($firstProject->equals($secondProject));
    }

    #[Test]
    public function doesNotRecordAnEventWhenTheRegistrationFails(): void
    {
        $organizationId = $this->givenAnOrganization('acme');

        try {
            ($this->handler)(new RegisterProjectCommand($organizationId->value, 'API', 'http://inseguro.example/repo.git'));
            self::fail('Debía rechazar la URL no https.');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $this->events->all());
        }
    }

    private function givenAnOrganization(string $slug): OrganizationId
    {
        $id = OrganizationId::generate();
        $this->organizations->save(Organization::create($id, ucfirst($slug), $slug, new \DateTimeImmutable()));

        return $id;
    }
}
