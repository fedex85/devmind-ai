<?php

declare(strict_types=1);

namespace App\Git\Domain;

/**
 * Archivo PHP de un repositorio que se puede analizar, sin su contenido.
 */
final readonly class SourceFile
{
    public function __construct(
        public string $path,
        public string $sha,
        public int $size,
    ) {
    }
}
