<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

/**
 * Patrón de ruta para identificadores UUID: lo que no lo cumple es un 404 antes de llegar al controlador.
 */
final class UuidRequirement
{
    public const PATTERN = '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}';

    private function __construct()
    {
    }
}
