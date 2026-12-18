<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Http\Web;

use App\Shared\Infrastructure\Http\UuidRequirement;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(
    '/app/organizations/{organizationId}/members',
    name: 'web_members_index',
    requirements: ['organizationId' => UuidRequirement::PATTERN],
    methods: ['GET'],
)]
final readonly class MembersPageController
{
    public function __construct(private MembersPageRenderer $page)
    {
    }

    public function __invoke(string $organizationId): Response
    {
        return $this->page->render($organizationId);
    }
}
