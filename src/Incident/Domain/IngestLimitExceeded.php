<?php

declare(strict_types=1);

namespace App\Incident\Domain;

final class IngestLimitExceeded extends \DomainException
{
    private function __construct(string $message, public readonly int $retryAfterSeconds)
    {
        parent::__construct($message);
    }

    public static function retryAfter(int $seconds): self
    {
        return new self('Se superó el límite de errores por minuto de esta clave.', max(1, $seconds));
    }
}
