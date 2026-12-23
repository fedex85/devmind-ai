<?php

declare(strict_types=1);

namespace App\Git\Infrastructure\GitHub;

use App\Git\Domain\RepositoryNotFound;
use App\Git\Domain\RepositoryRef;
use App\Git\Domain\RepositoryUnavailable;
use App\Git\Domain\SourceFile;
use App\Git\Domain\SourceFileContent;
use App\Git\Domain\SourceFileNotFound;
use App\Git\Domain\SourceFileReader;
use App\Git\Domain\SourceFileTooLarge;

/**
 * Lista y lee archivos PHP de la rama por defecto de un repositorio público.
 *
 * GitHub trunca los árboles muy grandes: en ese caso la lista queda incompleta.
 */
final readonly class GitHubSourceFileReader implements SourceFileReader
{
    private const MAX_FILES = 500;
    private const EXCLUDED_FOLDERS = ['vendor', 'node_modules', 'var'];

    public function __construct(private GitHubApi $api)
    {
    }

    public function phpFiles(RepositoryRef $ref): array
    {
        $data = $this->api->get($ref, 'git/trees/HEAD', ['recursive' => 1], emptyOnConflict: true);

        if ([] === $data) {
            return [];
        }

        $tree = $data['tree'] ?? null;

        if (!\is_array($tree)) {
            throw RepositoryUnavailable::create();
        }

        $files = [];

        foreach ($tree as $entry) {
            if (!\is_array($entry) || 'blob' !== ($entry['type'] ?? null)) {
                continue;
            }

            $path = $entry['path'] ?? null;
            $sha = $entry['sha'] ?? null;
            $size = $entry['size'] ?? null;

            if (\is_string($path) && \is_string($sha) && \is_int($size) && $size <= self::MAX_BYTES && self::isAllowed($path)) {
                $files[] = new SourceFile($path, $sha, $size);
            }
        }

        usort($files, static fn (SourceFile $a, SourceFile $b): int => strcmp($a->path, $b->path));

        return \array_slice($files, 0, self::MAX_FILES);
    }

    public function read(RepositoryRef $ref, string $path): SourceFileContent
    {
        if (!self::isAllowed($path)) {
            throw SourceFileNotFound::create();
        }

        $encodedPath = implode('/', array_map(rawurlencode(...), explode('/', $path)));

        try {
            $data = $this->api->get($ref, 'contents/'.$encodedPath);
        } catch (RepositoryNotFound) {
            throw SourceFileNotFound::create();
        }

        $sha = $data['sha'] ?? null;

        if ('file' !== ($data['type'] ?? null) || !\is_string($sha)) {
            throw SourceFileNotFound::create();
        }

        // GitHub no envía el contenido de los archivos grandes: el tamaño se comprueba antes de mirarlo.
        if (($data['size'] ?? 0) > self::MAX_BYTES) {
            throw SourceFileTooLarge::create();
        }

        $encoded = $data['content'] ?? null;
        $content = 'base64' === ($data['encoding'] ?? null) && \is_string($encoded) ? base64_decode($encoded, true) : false;

        if (false === $content || !mb_check_encoding($content, 'UTF-8')) {
            throw SourceFileNotFound::create();
        }

        if (\strlen($content) > self::MAX_BYTES) {
            throw SourceFileTooLarge::create();
        }

        return new SourceFileContent($path, $sha, $content);
    }

    /**
     * Solo rutas relativas y sin saltos a archivos PHP propios del repositorio.
     */
    private static function isAllowed(string $path): bool
    {
        $segments = explode('/', $path);

        foreach ($segments as $segment) {
            if (\in_array($segment, ['', '.', '..'], true)) {
                return false;
            }
        }

        $folders = \array_slice($segments, 0, -1);

        return str_ends_with($path, '.php') && [] === array_intersect($folders, self::EXCLUDED_FOLDERS);
    }
}
