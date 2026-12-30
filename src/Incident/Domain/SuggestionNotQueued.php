<?php

declare(strict_types=1);

namespace App\Incident\Domain;

final class SuggestionNotQueued extends \DomainException
{
    public static function create(?\Throwable $previous = null): self
    {
        return new self('No se pudo poner la sugerencia en cola. Inténtalo más tarde.', 0, $previous);
    }
}
