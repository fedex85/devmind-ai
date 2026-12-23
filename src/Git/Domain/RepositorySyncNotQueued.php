<?php

declare(strict_types=1);

namespace App\Git\Domain;

/**
 * No se pudo encolar la sincronización (p. ej., RabbitMQ caído). El mensaje es para el usuario:
 * el detalle técnico viaja en la excepción previa y queda solo en el log.
 */
final class RepositorySyncNotQueued extends \DomainException
{
    public static function create(?\Throwable $previous = null): self
    {
        return new self('No se pudo iniciar la sincronización. Inténtalo de nuevo en unos minutos.', 0, $previous);
    }
}
