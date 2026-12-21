<?php

declare(strict_types=1);

namespace App\Git\Domain;

/**
 * Puerto de salida: lectura de metadatos de un repositorio remoto (nunca de su código).
 *
 * Los fallos esperados se expresan con `RepositoryNotFound` y `RepositoryUnavailable`, que llevan
 * mensajes pensados para el usuario.
 */
interface RepositoryReader
{
    /**
     * @return list<Branch>
     */
    public function branches(RepositoryRef $ref): array;

    /**
     * @return list<Tag>
     */
    public function tags(RepositoryRef $ref): array;

    /**
     * @return list<CommitSummary> más recientes primero; vacía si el repositorio no tiene commits
     */
    public function recentCommits(RepositoryRef $ref, int $limit): array;
}
