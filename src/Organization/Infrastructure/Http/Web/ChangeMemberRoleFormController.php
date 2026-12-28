<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Http\Web;

use App\Identity\Infrastructure\Security\CurrentActor;
use App\Organization\Application\ChangeMemberRoleCommand;
use App\Organization\Application\ChangeMemberRoleHandler;
use App\Organization\Domain\LastAdminRequired;
use App\Organization\Domain\MemberNotFound;
use App\Organization\Domain\Permission;
use App\Organization\Domain\Role;
use App\Shared\Infrastructure\Http\CsrfGuard;
use App\Shared\Infrastructure\Http\UuidRequirement;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[Route(
    '/app/organizations/{organizationId}/members/{userId}/role',
    name: 'web_members_role',
    requirements: ['organizationId' => UuidRequirement::PATTERN, 'userId' => UuidRequirement::PATTERN],
    methods: ['POST'],
)]
final readonly class ChangeMemberRoleFormController
{
    public function __construct(
        private CsrfGuard $csrf,
        private CurrentActor $actor,
        private ChangeMemberRoleHandler $handler,
        private MembersPageRenderer $page,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Request $request, string $organizationId, string $userId): Response
    {
        $this->csrf->assertValid($request, 'member_role');

        $role = $request->request->get('role');
        $role = \is_string($role) ? $role : '';
        $actorId = $this->actor->id()->value;

        try {
            ($this->handler)(new ChangeMemberRoleCommand($actorId, $organizationId, $userId, $role));
        } catch (MemberNotFound|LastAdminRequired|\InvalidArgumentException $error) {
            return $this->page->render($organizationId, $error->getMessage(), status: Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Quien se quita el permiso de gestionar miembros ya no puede ver esa página: se le lleva al dashboard.
        $keepsAccess = $actorId !== $userId || (Role::tryFrom($role)?->can(Permission::ManageMembers) ?? false);

        return new RedirectResponse(
            $keepsAccess
                ? $this->urls->generate('web_members_index', ['organizationId' => $organizationId])
                : $this->urls->generate('web_organization_dashboard', ['organizationId' => $organizationId]),
            Response::HTTP_SEE_OTHER,
        );
    }
}
