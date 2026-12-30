<?php

declare(strict_types=1);

namespace App\Git\Domain;

/**
 * Puerto de salida: lectura de los pull requests de un repositorio remoto.
 */
interface PullRequestReader
{
    public const MAX = 100;

    /**
     * @return list<PullRequest> abiertos, los actualizados más recientemente primero; como mucho `MAX`
     *
     * @throws RepositoryNotFound
     * @throws RepositoryUnavailable
     */
    public function open(RepositoryRef $ref): array;
}
