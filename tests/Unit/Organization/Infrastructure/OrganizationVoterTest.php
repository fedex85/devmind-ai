<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Infrastructure;

use App\Identity\Domain\UserId;
use App\Identity\Infrastructure\Security\SecurityUser;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Organization\Infrastructure\Security\OrganizationVoter;
use App\Tests\Support\AccessFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class OrganizationVoterTest extends TestCase
{
    private AccessFixture $fixture;
    private OrganizationVoter $voter;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->voter = new OrganizationVoter($this->fixture->memberships);
    }

    /**
     * @return iterable<string, array{Role, string, int}>
     */
    public static function decisions(): iterable
    {
        yield 'admin ve proyectos' => [Role::Admin, 'projects.view', VoterInterface::ACCESS_GRANTED];
        yield 'admin registra proyectos' => [Role::Admin, 'projects.register', VoterInterface::ACCESS_GRANTED];
        yield 'admin gestiona miembros' => [Role::Admin, 'members.manage', VoterInterface::ACCESS_GRANTED];
        yield 'developer ve proyectos' => [Role::Developer, 'projects.view', VoterInterface::ACCESS_GRANTED];
        yield 'developer registra proyectos' => [Role::Developer, 'projects.register', VoterInterface::ACCESS_GRANTED];
        yield 'developer no gestiona miembros' => [Role::Developer, 'members.manage', VoterInterface::ACCESS_DENIED];
        yield 'viewer ve proyectos' => [Role::Viewer, 'projects.view', VoterInterface::ACCESS_GRANTED];
        yield 'viewer no registra proyectos' => [Role::Viewer, 'projects.register', VoterInterface::ACCESS_DENIED];
        yield 'viewer no gestiona miembros' => [Role::Viewer, 'members.manage', VoterInterface::ACCESS_DENIED];
    }

    #[Test]
    #[DataProvider('decisions')]
    public function decidesFromTheRoleOfTheMembership(Role $role, string $attribute, int $expected): void
    {
        $organizationId = $this->fixture->organization();
        $userId = $this->fixture->member($organizationId, $role);

        self::assertSame($expected, $this->voter->vote($this->tokenFor($userId), $organizationId, [$attribute]));
    }

    #[Test]
    public function aNonMemberIsDeniedEverything(): void
    {
        $organizationId = $this->fixture->organization();
        $stranger = $this->fixture->user();

        foreach (['projects.view', 'projects.register', 'members.manage'] as $attribute) {
            self::assertSame(
                VoterInterface::ACCESS_DENIED,
                $this->voter->vote($this->tokenFor($stranger), $organizationId, [$attribute]),
            );
        }
    }

    #[Test]
    public function aMembershipInAnotherOrganizationGrantsNothingHere(): void
    {
        $acme = $this->fixture->organization('acme');
        $globex = $this->fixture->organization('globex');
        $adminOfGlobex = $this->fixture->member($globex, Role::Admin);

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->voter->vote($this->tokenFor($adminOfGlobex), $acme, ['members.manage']),
        );
    }

    #[Test]
    public function aTokenWithoutAUserIsDenied(): void
    {
        $organizationId = $this->fixture->organization();

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->voter->vote(new NullToken(), $organizationId, ['projects.view']),
        );
    }

    #[Test]
    public function abstainsOnSubjectsAndAttributesItDoesNotKnow(): void
    {
        $organizationId = $this->fixture->organization();
        $userId = $this->fixture->member($organizationId, Role::Admin);
        $token = $this->tokenFor($userId);

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, 'no-es-una-organizacion', ['projects.view']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, $organizationId, ['ROLE_ADMIN']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, OrganizationId::generate(), ['permiso.inventado']));
    }

    private function tokenFor(UserId $userId): TokenInterface
    {
        $user = new SecurityUser($userId, $userId->value.'@example.com', 'hash');

        return new UsernamePasswordToken($user, 'main', $user->getRoles());
    }
}
