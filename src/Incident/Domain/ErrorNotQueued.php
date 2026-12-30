<?php

declare(strict_types=1);

namespace App\Incident\Domain;

final class ErrorNotQueued extends \DomainException
{
    public static function create(?\Throwable $previous = null): self
    {
        return new self('No se pudo aceptar el error ahora mismo. Inténtalo más tarde.', 0, $previous);
    }
}
