<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Http\Web;

use App\Identity\Domain\UserNotFound;
use App\Identity\Infrastructure\Security\CurrentActor;
use App\Organization\Application\AddMemberByEmailCommand;
use App\Organization\Application\AddMemberByEmailHandler;
use App\Organization\Domain\AlreadyMember;
use App\Shared\Infrastructure\Http\CsrfGuard;
use App\Shared\Infrastructure\Http\UuidRequirement;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[Route(
    '/app/organizations/{organizationId}/members',
    name: 'web_members_add',
    requirements: ['organizationId' => UuidRequirement::PATTERN],
    methods: ['POST'],
)]
final readonly class AddMemberFormController
{
    public function __construct(
        private CsrfGuard $csrf,
        private CurrentActor $actor,
        private AddMemberByEmailHandler $handler,
        private MembersPageRenderer $page,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Request $request, string $organizationId): Response
    {
        $this->csrf->assertValid($request, 'member_add');

        $email = $this->field($request, 'email');
        $role = $this->field($request, 'role');

        try {
            ($this->handler)(new AddMemberByEmailCommand($this->actor->id()->value, $organizationId, $email, $role));
        } catch (UserNotFound|AlreadyMember|\InvalidArgumentException $error) {
            // 422: Turbo solo pinta la respuesta de un formulario si es un error o una redirección.
            return $this->page->render($organizationId, $error->getMessage(), $email, $role, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new RedirectResponse($this->urls->generate('web_members_index', ['organizationId' => $organizationId]), Response::HTTP_SEE_OTHER);
    }

    private function field(Request $request, string $key): string
    {
        $value = $request->request->get($key);

        return \is_string($value) ? $value : '';
    }
}
