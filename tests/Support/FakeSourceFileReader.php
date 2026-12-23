<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Git\Domain\RepositoryRef;
use App\Git\Domain\SourceFile;
use App\Git\Domain\SourceFileContent;
use App\Git\Domain\SourceFileNotFound;
use App\Git\Domain\SourceFileReader;

/**
 * Sustituye a GitHub, también en el contenedor de pruebas (`when@test` de services.yaml).
 */
final class FakeSourceFileReader implements SourceFileReader
{
    /** @var array<string, SourceFileContent> */
    public array $files = [];

    /** Fallo al listar los archivos. */
    public ?\DomainException $failure = null;

    public int $listings = 0;

    public function put(string $path, string $sha, string $content = '<?php'): void
    {
        $this->files[$path] = new SourceFileContent($path, $sha, $content);
    }

    public function phpFiles(RepositoryRef $ref): array
    {
        ++$this->listings;

        if (null !== $this->failure) {
            throw $this->failure;
        }

        $files = array_map(
            static fn (SourceFileContent $file): SourceFile => new SourceFile($file->path, $file->sha, \strlen($file->content)),
            array_values($this->files),
        );
        usort($files, static fn (SourceFile $a, SourceFile $b): int => strcmp($a->path, $b->path));

        return $files;
    }

    public function read(RepositoryRef $ref, string $path): SourceFileContent
    {
        return $this->files[$path] ?? throw SourceFileNotFound::create();
    }
}
