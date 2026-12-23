<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Git\Domain\RepositoryRef;
use App\Git\Domain\SourceFileContent;
use App\Git\Domain\SourceFileNotFound;
use App\Git\Domain\SourceFileReader;

final class FakeSourceFileReader implements SourceFileReader
{
    /** @var array<string, SourceFileContent> */
    public array $files = [];

    public function put(string $path, string $sha, string $content = '<?php'): void
    {
        $this->files[$path] = new SourceFileContent($path, $sha, $content);
    }

    public function phpFiles(RepositoryRef $ref): array
    {
        return [];
    }

    public function read(RepositoryRef $ref, string $path): SourceFileContent
    {
        return $this->files[$path] ?? throw SourceFileNotFound::create();
    }
}
