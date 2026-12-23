<?php

declare(strict_types=1);

namespace App\Git\Domain;

final class SourceFileNotFound extends \DomainException
{
    public static function create(): self
    {
        return new self('El archivo no existe o no se puede analizar.');
    }
}
