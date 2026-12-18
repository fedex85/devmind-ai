<?php

declare(strict_types=1);

namespace App\Organization\Domain;

final class LastAdminRequired extends \DomainException
{
    public static function create(): self
    {
        return new self('La organización debe conservar al menos un administrador.');
    }
}
