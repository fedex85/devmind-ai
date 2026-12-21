<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine;

use App\Shared\Domain\TransactionManager;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Transacción de PostgreSQL. Los `flush()` de los repositorios dentro de la operación no confirman nada
 * hasta que termina: si algo falla, Doctrine deshace todo.
 */
final readonly class DoctrineTransactionManager implements TransactionManager
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function transactional(callable $operation): mixed
    {
        return $this->entityManager->wrapInTransaction(static fn (): mixed => $operation());
    }
}
