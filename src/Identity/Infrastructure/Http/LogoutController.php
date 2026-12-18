<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Http;

use Symfony\Component\Routing\Attribute\Route;

/**
 * La ruta existe para que el firewall la intercepte; esta acción nunca se ejecuta.
 */
#[Route('/logout', name: 'app_logout', methods: ['GET'])]
final readonly class LogoutController
{
    public function __invoke(): never
    {
        throw new \LogicException('El logout lo gestiona el firewall de seguridad.');
    }
}
