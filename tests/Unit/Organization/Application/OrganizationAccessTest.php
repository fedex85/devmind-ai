<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Application;

use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;
use App\Organization\Domain\Role;
use App\Tests\Support\AccessFixture;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class OrganizationAccessTest extends TestCase
{
    #[Test]
    public function allowsWhatTheRoleOfTheMemberAllows(): void
    {
        $fixture = new AccessFixture();
        $organizationId = $fixture->organization();
        $admin = $fixture->member($organizationId, Role::Admin);

        $fixture->access()->assertCan($organizationId, $admin, Permission::ManageMembers);

        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function deniesWhatTheRoleDoesNotAllow(): void
    {
        $fixture = new AccessFixture();
        $organizationId = $fixture->organization();
        $viewer = $fixture->member($organizationId, Role::Viewer);

        $this->expectException(AccessDenied::class);

        $fixture->access()->assertCan($organizationId, $viewer, Permission::RegisterProject);
    }

    #[Test]
    public function deniesAUserWhoIsNotAMember(): void
    {
        $fixture = new AccessFixture();
        $organizationId = $fixture->organization();

        $this->expectException(AccessDenied::class);

        $fixture->access()->assertCan($organizationId, $fixture->user(), Permission::ViewProjects);
    }

    #[Test]
    public function aRoleInOneOrganizationGivesNothingInAnother(): void
    {
        $fixture = new AccessFixture();
        $acme = $fixture->organization('acme');
        $globex = $fixture->organization('globex');
        $adminOfAcme = $fixture->member($acme, Role::Admin);

        $this->expectException(AccessDenied::class);

        $fixture->access()->assertCan($globex, $adminOfAcme, Permission::ViewProjects);
    }

    #[Test]
    public function theDenialDoesNotRevealWhetherTheOrganizationExists(): void
    {
        $fixture = new AccessFixture();
        $existing = $fixture->organization();
        $stranger = $fixture->user();

        $denialMessage = static function (callable $attempt): string {
            try {
                $attempt();
            } catch (AccessDenied $exception) {
                return $exception->getMessage();
            }

            self::fail('Debía denegar el acceso.');
        };

        $forExisting = $denialMessage(static fn () => $fixture->access()->assertCan($existing, $stranger, Permission::ViewProjects));
        $forMissing = $denialMessage(static fn () => $fixture->access()->assertCan(OrganizationId::generate(), $stranger, Permission::ViewProjects));

        self::assertSame($forExisting, $forMissing);
    }
}
