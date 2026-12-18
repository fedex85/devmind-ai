<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Http;

use App\Identity\Infrastructure\Security\SecurityUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Devuelve el usuario autenticado. El `access_control` ya exige sesión; la comprobación de tipo es defensa en profundidad.
 */
#[Route('/me', name: 'app_me', methods: ['GET'])]
final readonly class MeController
{
    public function __construct(private Security $security)
    {
    }

    public function __invoke(): JsonResponse
    {
        $user = $this->security->getUser();
        if (!$user instanceof SecurityUser) {
            return new JsonResponse(['error' => 'No autenticado.'], Response::HTTP_UNAUTHORIZED);
        }

        return new JsonResponse([
            'id' => $user->id()->value,
            'email' => $user->getUserIdentifier(),
        ]);
    }
}
