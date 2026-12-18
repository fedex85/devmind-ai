<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use App\Identity\Domain\UserId;
use App\Organization\Domain\AccessDenied;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * El actor de cada caso de uso sale SIEMPRE de la sesión autenticada, nunca del cuerpo ni de la URL.
 */
final readonly class CurrentActor
{
    public function __construct(private Security $security)
    {
    }

    public function id(): UserId
    {
        $user = $this->security->getUser();

        if (!$user instanceof SecurityUser) {
            throw AccessDenied::create();
        }

        return $user->id();
    }
}
