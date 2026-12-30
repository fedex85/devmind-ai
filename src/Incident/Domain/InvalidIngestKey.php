<?php

declare(strict_types=1);

namespace App\Incident\Domain;

/**
 * La clave de envío falta, tiene mal formato, no existe o se revocó: siempre el mismo error.
 */
final class InvalidIngestKey extends \DomainException
{
    public static function create(): self
    {
        return new self('La clave de envío no es válida.');
    }
}
