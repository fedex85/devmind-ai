<?php

declare(strict_types=1);

namespace App\Git\Domain;

/**
 * Metadatos de un pull request abierto. El título y los nombres los escribe cualquiera: hay que escaparlos al mostrarlos.
 */
final readonly class PullRequest
{
    /**
     * @param string $authorName vacío si la cuenta ya no existe
     * @param string $headBranch rama con los cambios; si es de un fork, `propietario:rama`
     */
    public function __construct(
        public int $number,
        public string $title,
        public string $authorName,
        public string $headBranch,
        public string $headSha,
        public string $baseBranch,
        public bool $draft,
        public \DateTimeImmutable $updatedAt,
    ) {
    }
}
