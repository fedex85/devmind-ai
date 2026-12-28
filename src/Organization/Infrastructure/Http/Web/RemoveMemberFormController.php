<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Http\Web;

use App\Identity\Infrastructure\Security\CurrentActor;
use App\Organization\Application\RemoveMemberCommand;
use App\Organization\Application\RemoveMemberHandler;
use App\Organization\Domain\LastAdminRequired;
use App\Organization\Domain\MemberNotFound;
use App\Shared\Infrastructure\Http\CsrfGuard;
use App\Shared\Infrastructure\Http\UuidRequirement;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[Route(
    '/app/organizations/{organizationId}/members/{userId}/remove',
    name: 'web_members_remove',
    requirements: ['organizationId' => UuidRequirement::PATTERN, 'userId' => UuidRequirement::PATTERN],
    methods: ['POST'],
)]
final readonly class RemoveMemberFormController
{
    public function __construct(
        private CsrfGuard $csrf,
        private CurrentActor $actor,
        private RemoveMemberHandler $handler,
        private MembersPageRenderer $page,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Request $request, string $organizationId, string $userId): Response
    {
        $this->csrf->assertValid($request, 'member_remove');

        $actorId = $this->actor->id()->value;

        try {
            ($this->handler)(new RemoveMemberCommand($actorId, $organizationId, $userId));
        } catch (MemberNotFound|LastAdminRequired $error) {
            return $this->page->render($organizationId, $error->getMessage(), status: Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Quien se quita a sí mismo ya no pertenece a la organización: se le lleva al inicio.
        return new RedirectResponse(
            $actorId === $userId
                ? $this->urls->generate('app_home')
                : $this->urls->generate('web_members_index', ['organizationId' => $organizationId]),
            Response::HTTP_SEE_OTHER,
        );
    }
}
