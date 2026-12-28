<?php

declare(strict_types=1);

namespace App\Git\Domain;

/**
 * Contenido de un archivo. Es texto de terceros: no es de fiar.
 */
final readonly class SourceFileContent
{
    public function __construct(
        public string $path,
        public string $sha,
        public string $content,
    ) {
    }
}
