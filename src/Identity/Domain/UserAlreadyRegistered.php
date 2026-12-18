<?php

declare(strict_types=1);

namespace App\Identity\Domain;

final class UserAlreadyRegistered extends \DomainException
{
    public static function withEmail(string $email): self
    {
        return new self(\sprintf('Ya existe un usuario con el email "%s".', $email));
    }
}
