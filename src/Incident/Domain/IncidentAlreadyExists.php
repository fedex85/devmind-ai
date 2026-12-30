<?php

declare(strict_types=1);

namespace App\Incident\Domain;

final class IncidentAlreadyExists extends \DomainException
{
    public static function create(): self
    {
        return new self('Ya existe una incidencia para ese error.');
    }
}
