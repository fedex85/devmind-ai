<?php

declare(strict_types=1);

namespace App\Analysis\Domain;

/**
 * No se pudo obtener un análisis. Los mensajes son para el usuario: nunca incluyen la clave,
 * el cuerpo de la respuesta ni detalles del fallo.
 */
final class AnalysisUnavailable extends \DomainException
{
    private function __construct(string $message, public readonly ?int $retryAfterSeconds = null)
    {
        parent::__construct($message);
    }

    public static function create(): self
    {
        return new self('El servicio de análisis no está disponible ahora mismo. Inténtalo más tarde.');
    }

    public static function notConfigured(): self
    {
        return new self('El análisis con IA no está configurado.');
    }

    public static function rateLimited(?int $retryAfterSeconds): self
    {
        return new self('Se alcanzó el límite del servicio de análisis. Inténtalo más tarde.', $retryAfterSeconds);
    }

    public static function tooLarge(): self
    {
        return new self('El archivo es demasiado grande para el servicio de análisis.');
    }

    public static function invalidAnswer(): self
    {
        return new self('El servicio de análisis devolvió una respuesta que no se pudo usar.');
    }
}
