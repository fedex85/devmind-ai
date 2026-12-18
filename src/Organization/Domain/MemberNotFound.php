<?php

declare(strict_types=1);

namespace App\Organization\Domain;

final class MemberNotFound extends \DomainException
{
    public static function create(): self
    {
        return new self('El usuario no es miembro de la organización.');
    }
}
