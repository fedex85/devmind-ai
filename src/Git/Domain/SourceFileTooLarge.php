<?php

declare(strict_types=1);

namespace App\Git\Domain;

final class SourceFileTooLarge extends \DomainException
{
    public static function create(): self
    {
        return new self('El archivo es demasiado grande para analizarlo (máximo 12.000 bytes).');
    }
}
