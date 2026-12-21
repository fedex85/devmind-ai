<?php

declare(strict_types=1);

namespace App\Git\Domain;

/**
 * El repositorio no existe o no es público. GitHub responde igual en ambos casos y nosotros tampoco los distinguimos.
 */
final class RepositoryNotFound extends \DomainException
{
    public static function create(): self
    {
        return new self('El repositorio no existe o no es público.');
    }
}
