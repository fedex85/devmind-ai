<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Http\Web;

use App\Identity\Infrastructure\Security\CurrentActor;
use App\Organization\Application\ListMembersHandler;
use App\Organization\Application\ListMembersQuery;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * Pinta la página de miembros: la comparten el GET y los POST que vuelven con un error.
 */
final readonly class MembersPageRenderer
{
    public function __construct(
        private ListMembersHandler $members,
        private CurrentActor $actor,
        private Environment $twig,
    ) {
    }

    public function render(string $organizationId, ?string $error = null, string $email = '', string $role = 'viewer', int $status = Response::HTTP_OK): Response
    {
        return new Response($this->twig->render('member/index.html.twig', [
            'organizationId' => OrganizationId::fromString($organizationId),
            'members' => ($this->members)(new ListMembersQuery($this->actor->id()->value, $organizationId)),
            'roles' => Role::cases(),
            'error' => $error,
            'email' => $email,
            'selectedRole' => $role,
        ]), $status);
    }
}
