<?php

declare(strict_types=1);

namespace App\Health\Domain;

/**
 * Puerto de salida: comprueba una dependencia del sistema (PHP, PostgreSQL, MongoDB, Redis, RabbitMQ...).
 *
 * Cada fase añade su adaptador en Infrastructure sin tocar el caso de uso (principio abierto/cerrado).
 */
interface DependencyProbe
{
    public function name(): string;

    public function check(): ProbeResult;
}
