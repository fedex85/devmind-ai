<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Http;

use App\Identity\Infrastructure\Security\SecurityUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Twig\Environment;

/**
 * Muestra el formulario. La autenticación del POST la hace el firewall (form_login), no este controlador.
 */
#[Route('/login', name: 'app_login', methods: ['GET', 'POST'])]
final readonly class LoginController
{
    public function __construct(
        private Environment $twig,
        private AuthenticationUtils $authenticationUtils,
        private Security $security,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(): Response
    {
        if ($this->security->getUser() instanceof SecurityUser) {
            return new RedirectResponse($this->urls->generate('app_home'));
        }

        return new Response($this->twig->render('security/login.html.twig', [
            'last_username' => $this->authenticationUtils->getLastUsername(),
            // Mensaje único: no se distingue entre email desconocido y contraseña incorrecta.
            'has_error' => null !== $this->authenticationUtils->getLastAuthenticationError(),
        ]));
    }
}
