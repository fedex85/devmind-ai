<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Identity\Domain\UserId;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Organization\Infrastructure\Persistence\Doctrine\DoctrineMembershipRepository;
use App\Tests\Support\WebIntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class MembersPageTest extends WebIntegrationTestCase
{
    #[Test]
    public function anonymousVisitorsAreSentToTheLogin(): void
    {
        $this->client->request('GET', $this->url(OrganizationId::generate()));

        self::assertResponseRedirects();
        self::assertStringEndsWith('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    #[Test]
    public function anAdminSeesTheMembersWithTheirRoles(): void
    {
        [$acme, , $luis] = $this->organizationWith(Role::Admin, Role::Developer);
        $this->logIn('ana@example.com');

        $crawler = $this->client->request('GET', $this->url($acme));

        self::assertResponseIsSuccessful();
        $rows = $crawler->filter('[data-member]');
        self::assertCount(2, $rows);
        self::assertStringContainsString('ana@example.com', $rows->eq(0)->text());
        self::assertSame('admin', $rows->eq(0)->filter('select[name="role"] option[selected]')->attr('value'));
        self::assertStringContainsString('luis@example.com', $rows->eq(1)->text());
        self::assertSame('developer', $rows->eq(1)->filter('select[name="role"] option[selected]')->attr('value'));
        self::assertSame($this->roleUrl($acme, $luis), $rows->eq(1)->filter('form[data-role-form]')->attr('action'));
    }

    #[Test]
    public function developersAndViewersGetForbiddenOnThePage(): void
    {
        foreach ([Role::Developer, Role::Viewer] as $role) {
            $organization = $this->createOrganization('org-'.$role->value);
            $this->addMember($organization, $this->registerUser($role->value.'@example.com'), $role);
            $this->switchUser($role->value.'@example.com');

            $crawler = $this->client->request('GET', $this->url($organization));

            self::assertResponseStatusCodeSame(403, $role->value);
            self::assertCount(1, $crawler->filter('[data-error="403"]'));
        }
    }

    #[Test]
    public function aForeignAndANonexistentOrganizationProduceTheSame403(): void
    {
        $this->organizationWith(Role::Admin);
        $secret = $this->createOrganization('secreto');
        $this->addMember($secret, $this->registerUser('otro@example.com'), Role::Admin);
        $this->logIn('ana@example.com');

        $this->client->request('GET', $this->url($secret));
        self::assertResponseStatusCodeSame(403);
        $foreign = (string) $this->client->getResponse()->getContent();

        $this->client->request('GET', $this->url(OrganizationId::generate()));
        self::assertResponseStatusCodeSame(403);

        self::assertSame($foreign, (string) $this->client->getResponse()->getContent());
    }

    #[Test]
    public function anAdminAddsAnExistingUserByEmail(): void
    {
        [$acme] = $this->organizationWith(Role::Admin);
        $this->registerUser('nueva@example.com');
        $this->logIn('ana@example.com');
        $token = $this->csrfToken($this->url($acme), $this->url($acme));

        $this->client->request('POST', $this->url($acme), ['_csrf_token' => $token, 'email' => ' Nueva@Example.com ', 'role' => 'viewer']);

        self::assertResponseStatusCodeSame(303);
        $crawler = $this->client->request('GET', $this->url($acme));
        self::assertCount(2, $crawler->filter('[data-member]'));
        self::assertStringContainsString('nueva@example.com', $crawler->filter('[data-member]')->eq(1)->text());
    }

    #[Test]
    public function anUnknownEmailShowsAnInlineErrorAndKeepsTheInput(): void
    {
        [$acme] = $this->organizationWith(Role::Admin);
        $this->logIn('ana@example.com');
        $token = $this->csrfToken($this->url($acme), $this->url($acme));

        $crawler = $this->client->request('POST', $this->url($acme), ['_csrf_token' => $token, 'email' => 'nadie@example.com', 'role' => 'developer']);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $crawler->filter('[data-form-error]'));
        self::assertSame('nadie@example.com', $crawler->filter('input[name="email"]')->attr('value'));
        self::assertCount(1, $crawler->filter('[data-member]'));
    }

    #[Test]
    public function anInvalidEmailOrAnExistingMemberShowAnInlineError(): void
    {
        [$acme] = $this->organizationWith(Role::Admin, Role::Viewer);
        $this->logIn('ana@example.com');
        $token = $this->csrfToken($this->url($acme), $this->url($acme));

        foreach (['no-es-un-email', 'luis@example.com'] as $email) {
            $crawler = $this->client->request('POST', $this->url($acme), ['_csrf_token' => $token, 'email' => $email, 'role' => 'viewer']);

            self::assertResponseStatusCodeSame(422, $email);
            self::assertCount(1, $crawler->filter('[data-form-error]'), $email);
        }
    }

    #[Test]
    public function anAdminChangesTheRoleOfAMember(): void
    {
        [$acme, , $luis] = $this->organizationWith(Role::Admin, Role::Viewer);
        $this->logIn('ana@example.com');
        $token = $this->csrfToken($this->url($acme), $this->roleUrl($acme, $luis));

        $this->client->request('POST', $this->roleUrl($acme, $luis), ['_csrf_token' => $token, 'role' => 'developer']);

        self::assertResponseStatusCodeSame(303);
        $crawler = $this->client->request('GET', $this->url($acme));
        self::assertSame('developer', $crawler->filter('[data-member]')->eq(1)->filter('select[name="role"] option[selected]')->attr('value'));
    }

    #[Test]
    public function theLastAdminCannotBeDemotedAndThePageDoesNotBreak(): void
    {
        [$acme, $ana] = $this->organizationWith(Role::Admin, Role::Viewer);
        $this->logIn('ana@example.com');
        $token = $this->csrfToken($this->url($acme), $this->roleUrl($acme, $ana));

        $crawler = $this->client->request('POST', $this->roleUrl($acme, $ana), ['_csrf_token' => $token, 'role' => 'viewer']);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $crawler->filter('[data-form-error]'));
        self::assertSame('admin', $crawler->filter('[data-member]')->eq(0)->filter('select[name="role"] option[selected]')->attr('value'));
        self::assertSame(Role::Admin, $this->roleOf($acme, $ana));
    }

    #[Test]
    public function theLastAdminCannotBeRemovedAndThePageDoesNotBreak(): void
    {
        [$acme, $ana] = $this->organizationWith(Role::Admin, Role::Viewer);
        $this->logIn('ana@example.com');
        $token = $this->csrfToken($this->url($acme), $this->removeUrl($acme, $ana));

        $crawler = $this->client->request('POST', $this->removeUrl($acme, $ana), ['_csrf_token' => $token]);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $crawler->filter('[data-form-error]'));
        self::assertCount(2, $crawler->filter('[data-member]'));
        self::assertSame(Role::Admin, $this->roleOf($acme, $ana));
    }

    #[Test]
    public function anAdminRemovesAMember(): void
    {
        [$acme, , $luis] = $this->organizationWith(Role::Admin, Role::Viewer);
        $this->logIn('ana@example.com');
        $token = $this->csrfToken($this->url($acme), $this->removeUrl($acme, $luis));

        $this->client->request('POST', $this->removeUrl($acme, $luis), ['_csrf_token' => $token]);

        self::assertResponseStatusCodeSame(303);
        self::assertNull($this->roleOf($acme, $luis));
        self::assertCount(1, $this->client->request('GET', $this->url($acme))->filter('[data-member]'));
    }

    #[Test]
    public function anAdminThatDemotesItselfIsSentToTheDashboard(): void
    {
        [$acme, $ana] = $this->organizationWith(Role::Admin, Role::Admin);
        $this->logIn('ana@example.com');
        $token = $this->csrfToken($this->url($acme), $this->roleUrl($acme, $ana));

        $this->client->request('POST', $this->roleUrl($acme, $ana), ['_csrf_token' => $token, 'role' => 'developer']);

        // Ya no puede gestionar miembros: la página de miembros le daría un 403.
        self::assertResponseStatusCodeSame(303);
        self::assertStringEndsWith('/app/organizations/'.$acme->value, (string) $this->client->getResponse()->headers->get('Location'));
        self::assertSame(Role::Developer, $this->roleOf($acme, $ana));
    }

    #[Test]
    public function anAdminThatLeavesTheOrganizationIsSentToTheHome(): void
    {
        [$acme, $ana] = $this->organizationWith(Role::Admin, Role::Admin);
        $this->logIn('ana@example.com');
        $token = $this->csrfToken($this->url($acme), $this->removeUrl($acme, $ana));

        $this->client->request('POST', $this->removeUrl($acme, $ana), ['_csrf_token' => $token]);

        self::assertResponseStatusCodeSame(303);
        self::assertStringEndsWith('/app', (string) $this->client->getResponse()->headers->get('Location'));
        self::assertNull($this->roleOf($acme, $ana));
    }

    #[Test]
    public function aDeveloperThatForcesThePostsGets403AndNothingChanges(): void
    {
        $acme = $this->createOrganization('acme');
        $other = $this->createOrganization('otra');
        $boss = $this->registerUser('boss@example.com');
        $dev = $this->registerUser('dev@example.com');
        $viewer = $this->registerUser('viewer@example.com');
        $this->registerUser('nueva@example.com');
        $this->addMember($acme, $boss, Role::Admin);
        $this->addMember($acme, $dev, Role::Developer);
        $this->addMember($acme, $viewer, Role::Viewer);
        // Administra otra organización: de ahí toma tokens CSRF válidos (son de sesión) para forzar los POST.
        $this->addMember($other, $dev, Role::Admin);
        $this->logIn('dev@example.com');
        $add = $this->csrfToken($this->url($other), $this->url($other));
        $role = $this->csrfToken($this->url($other), $this->roleUrl($other, $dev));
        $remove = $this->csrfToken($this->url($other), $this->removeUrl($other, $dev));

        $this->client->request('POST', $this->url($acme), ['_csrf_token' => $add, 'email' => 'nueva@example.com', 'role' => 'admin']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $this->roleUrl($acme, $viewer), ['_csrf_token' => $role, 'role' => 'admin']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $this->removeUrl($acme, $viewer), ['_csrf_token' => $remove]);
        self::assertResponseStatusCodeSame(403);

        self::assertCount(3, $this->memberships()->ofOrganization($acme));
        self::assertSame(Role::Viewer, $this->roleOf($acme, $viewer));
    }

    #[Test]
    public function aPostWithoutAValidCsrfTokenChangesNothing(): void
    {
        [$acme, , $luis] = $this->organizationWith(Role::Admin, Role::Viewer);
        $this->logIn('ana@example.com');
        $this->client->request('GET', $this->url($acme));

        $this->client->request('POST', $this->roleUrl($acme, $luis), ['role' => 'admin']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $this->removeUrl($acme, $luis), ['_csrf_token' => 'inventado']);
        self::assertResponseStatusCodeSame(403);

        self::assertSame(Role::Viewer, $this->roleOf($acme, $luis));
    }

    /**
     * Crea la organización `acme` con `ana@example.com` y `luis@example.com` con los roles dados.
     *
     * @return array{0: OrganizationId, 1: UserId, 2: UserId}
     */
    private function organizationWith(Role $anaRole, ?Role $luisRole = null): array
    {
        $acme = $this->createOrganization('acme');
        $ana = $this->registerUser('ana@example.com');
        $luis = $this->registerUser('luis@example.com');
        $this->addMember($acme, $ana, $anaRole);
        if (null !== $luisRole) {
            $this->addMember($acme, $luis, $luisRole);
        }

        return [$acme, $ana, $luis];
    }

    /** Cierra la sesión actual y entra con otro usuario: `/login` redirige si ya hay sesión. */
    private function switchUser(string $email): void
    {
        $this->client->request('GET', '/logout');
        $this->logIn($email);
    }

    private function memberships(): DoctrineMembershipRepository
    {
        $this->entityManager->clear();

        return new DoctrineMembershipRepository($this->entityManager);
    }

    private function roleOf(OrganizationId $organizationId, UserId $userId): ?Role
    {
        return $this->memberships()->ofUser($organizationId, $userId)?->role();
    }

    /**
     * @return non-empty-string
     */
    private function url(OrganizationId $organizationId): string
    {
        return '/app/organizations/'.$organizationId->value.'/members';
    }

    /**
     * @return non-empty-string
     */
    private function roleUrl(OrganizationId $organizationId, UserId $userId): string
    {
        return $this->url($organizationId).'/'.$userId->value.'/role';
    }

    /**
     * @return non-empty-string
     */
    private function removeUrl(OrganizationId $organizationId, UserId $userId): string
    {
        return $this->url($organizationId).'/'.$userId->value.'/remove';
    }
}
