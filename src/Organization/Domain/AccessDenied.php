<?php

declare(strict_types=1);

namespace App\Organization\Domain;

/**
 * Mensaje genérico a propósito: no revela si la organización existe ni si el usuario es miembro (OWASP A01).
 */
final class AccessDenied extends \DomainException
{
    public static function create(): self
    {
        return new self('Acceso denegado.');
    }
}
