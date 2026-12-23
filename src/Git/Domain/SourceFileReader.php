<?php

declare(strict_types=1);

namespace App\Git\Domain;

/**
 * Puerto de salida: lectura del código de un repositorio remoto, limitada a archivos PHP pequeños.
 */
interface SourceFileReader
{
    /** Tamaño máximo analizable: mantiene cada análisis dentro del plan gratuito del proveedor de IA. */
    public const MAX_BYTES = 12_000;

    /**
     * @return list<SourceFile> ordenados por ruta
     */
    public function phpFiles(RepositoryRef $ref): array;

    public function read(RepositoryRef $ref, string $path): SourceFileContent;
}
