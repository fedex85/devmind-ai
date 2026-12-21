<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Domain\TransactionManager;

/**
 * Doble de pruebas: ejecuta la operación en el momento y cuenta cuántas transacciones se abrieron.
 * No deshace nada; la atomicidad real se prueba en integración con PostgreSQL.
 */
final class RecordingTransactionManager implements TransactionManager
{
    public int $transactions = 0;

    public function transactional(callable $operation): mixed
    {
        ++$this->transactions;

        return $operation();
    }
}
