<?php

declare(strict_types=1);

namespace App\Incident\Domain;

/**
 * La incidencia no existe en la organización indicada; una de otra organización produce el mismo error.
 */
final class IncidentNotFound extends \DomainException
{
    public static function create(): self
    {
        return new self('La incidencia no existe.');
    }
}
