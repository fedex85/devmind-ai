<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Http\Web;

use App\Identity\Infrastructure\Security\CurrentActor;
use App\Organization\Application\ListMyOrganizationsHandler;
use App\Organization\Application\ListMyOrganizationsQuery;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * Inicio tras el login: las organizaciones del usuario y el formulario para crear otra.
 */
#[Route('/app', name: 'app_home', methods: ['GET'])]
final readonly class HomeController
{
    public function __construct(
        private ListMyOrganizationsHandler $organizations,
        private CurrentActor $actor,
        private Environment $twig,
    ) {
    }

    public function __invoke(): Response
    {
        return new Response($this->twig->render('home.html.twig', [
            'organizations' => ($this->organizations)(new ListMyOrganizationsQuery($this->actor->id()->value)),
            'error' => null,
            'name' => '',
            'slug' => '',
        ]));
    }
}
