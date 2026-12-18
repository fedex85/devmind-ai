<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Puerto de salida para obtener la hora actual: permite fijarla en las pruebas.
 */
interface Clock
{
    public function now(): \DateTimeImmutable;
}
