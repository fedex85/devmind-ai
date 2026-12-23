<?php

declare(strict_types=1);

namespace App\Git\Domain;

/**
 * Qué rutas de un repositorio se pueden analizar: archivos PHP propios, con ruta relativa y sin saltos.
 */
final class SourcePath
{
    private const MAX_LENGTH = 500;
    private const EXCLUDED_FOLDERS = ['vendor', 'node_modules', 'var'];

    public static function isAnalyzable(string $path): bool
    {
        $segments = explode('/', $path);

        foreach ($segments as $segment) {
            if (\in_array($segment, ['', '.', '..'], true)) {
                return false;
            }
        }

        return \strlen($path) <= self::MAX_LENGTH
            && str_ends_with($path, '.php')
            && [] === array_intersect(\array_slice($segments, 0, -1), self::EXCLUDED_FOLDERS);
    }
}
