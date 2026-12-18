<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Application;

use App\Organization\Application\CreateOrganizationCommand;
use App\Organization\Application\CreateOrganizationHandler;
use App\Organization\Domain\OrganizationAlreadyExists;
use App\Tests\Support\FixedClock;
use App\Tests\Support\InMemoryOrganizationRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CreateOrganizationHandlerTest extends TestCase
{
    private InMemoryOrganizationRepository $organizations;
    private CreateOrganizationHandler $handler;

    protected function setUp(): void
    {
        $this->organizations = new InMemoryOrganizationRepository();
        $this->handler = new CreateOrganizationHandler($this->organizations, new FixedClock());
    }

    #[Test]
    public function createsAndPersistsTheOrganization(): void
    {
        $id = ($this->handler)(new CreateOrganizationCommand('Acme Corp', 'acme-corp'));

        $saved = $this->organizations->ofId($id) ?? self::fail('La organización no se guardó.');
        self::assertSame('Acme Corp', $saved->name());
        self::assertSame('acme-corp', $saved->slug());
        self::assertEquals((new FixedClock())->now(), $saved->createdAt());
    }

    #[Test]
    public function rejectsADuplicatedSlug(): void
    {
        ($this->handler)(new CreateOrganizationCommand('Acme Corp', 'acme-corp'));

        $this->expectException(OrganizationAlreadyExists::class);

        ($this->handler)(new CreateOrganizationCommand('Otra Acme', 'acme-corp'));
    }
}
