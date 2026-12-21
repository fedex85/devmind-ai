<?php

declare(strict_types=1);

namespace App\Project\Domain;

/**
 * El proyecto no existe en la organización indicada. Un proyecto de otra organización produce el mismo
 * error que uno inexistente: no se revela que existe (OWASP A01).
 */
final class ProjectNotFound extends \DomainException
{
    public static function create(): self
    {
        return new self('El proyecto no existe.');
    }
}
