<?php

declare(strict_types=1);

namespace App\Git\Domain;

/**
 * No se pudo leer el repositorio por un motivo ajeno a su contenido. Los mensajes son para el usuario:
 * nunca incluyen la URL consultada, el cuerpo de la respuesta ni detalles del fallo.
 */
final class RepositoryUnavailable extends \DomainException
{
    public static function create(): self
    {
        return new self('GitHub no está disponible ahora mismo. Inténtalo más tarde.');
    }

    public static function rateLimited(): self
    {
        return new self('Se alcanzó el límite de peticiones a GitHub. Inténtalo más tarde.');
    }
}
