<?php

declare(strict_types=1);

namespace App\Incident\Domain;

/**
 * Puerto de salida: limita cuántos errores puede enviar una clave.
 */
interface IngestLimiter
{
    /**
     * @throws IngestLimitExceeded
     */
    public function consume(IngestKeyId $keyId): void;
}
