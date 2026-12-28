<?php

declare(strict_types=1);

namespace App\Git\Domain;

/**
 * Metadatos de un commit: solo lo necesario para el historial, nunca el contenido del cambio.
 */
final readonly class CommitSummary
{
    public function __construct(
        public string $sha,
        public string $authorName,
        public string $message,
        public \DateTimeImmutable $committedAt,
    ) {
    }
}
