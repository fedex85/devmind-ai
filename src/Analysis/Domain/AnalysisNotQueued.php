<?php

declare(strict_types=1);

namespace App\Analysis\Domain;

final class AnalysisNotQueued extends \DomainException
{
    public static function create(?\Throwable $previous = null): self
    {
        return new self('No se pudo poner el análisis en cola. Inténtalo más tarde.', 0, $previous);
    }
}
