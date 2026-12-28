<?php

declare(strict_types=1);

namespace App\Identity\Domain;

final class UserNotFound extends \DomainException
{
    public static function withId(UserId $id): self
    {
        return new self(\sprintf('No existe el usuario %s.', $id));
    }

    public static function withEmail(string $email): self
    {
        return new self(\sprintf('No hay ningún usuario registrado con el email %s.', $email));
    }
}
