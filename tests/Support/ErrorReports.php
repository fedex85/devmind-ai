<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Incident\Domain\ErrorReport;
use App\Incident\Domain\EventId;

/**
 * Errores de ejemplo para las pruebas.
 */
final class ErrorReports
{
    public static function at(string $occurredAt, string $level = 'error', string $message = 'Pedido 42 no encontrado'): ErrorReport
    {
        return ErrorReport::create(
            EventId::generate(),
            $level,
            'App\OrderNotFound',
            $message,
            'src/Order.php',
            12,
            '#0 {main}',
            'prod',
            new \DateTimeImmutable($occurredAt),
        );
    }
}
