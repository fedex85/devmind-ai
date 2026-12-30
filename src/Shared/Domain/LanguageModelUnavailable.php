<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * No se pudo obtener una respuesta útil del modelo. Los mensajes son para el usuario: nunca incluyen la
 * clave, el cuerpo de la respuesta ni detalles del fallo.
 */
final class LanguageModelUnavailable extends \DomainException
{
    private function __construct(string $message, public readonly ?int $retryAfterSeconds = null)
    {
        parent::__construct($message);
    }

    public static function create(): self
    {
        return new self('El servicio de IA no está disponible ahora mismo. Inténtalo más tarde.');
    }

    public static function notConfigured(): self
    {
        return new self('La IA no está configurada.');
    }

    public static function rateLimited(?int $retryAfterSeconds): self
    {
        return new self('Se alcanzó el límite del servicio de IA. Inténtalo más tarde.', $retryAfterSeconds);
    }

    public static function tooLarge(): self
    {
        return new self('El texto es demasiado grande para el servicio de IA.');
    }

    public static function invalidAnswer(): self
    {
        return new self('El servicio de IA devolvió una respuesta que no se pudo usar.');
    }
}
