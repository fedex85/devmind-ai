<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Puerto de salida: ejecuta varias escrituras como una sola unidad. Si la operación lanza una excepción,
 * no queda guardado nada de lo que hizo dentro, y la excepción se propaga.
 */
interface TransactionManager
{
    /**
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    public function transactional(callable $operation): mixed;
}
