<?php

declare(strict_types=1);

namespace App\Git\Domain;

use App\Shared\Domain\GitHubRepositoryUrl;

/**
 * Identifica un repositorio de GitHub por propietario y nombre. Se obtiene de la URL del proyecto.
 */
final readonly class RepositoryRef implements \Stringable
{
    private function __construct(
        public string $owner,
        public string $name,
    ) {
    }

    public static function fromUrl(string $url): self
    {
        $parsed = GitHubRepositoryUrl::tryParse($url) ?? throw UnsupportedRepository::create();

        return new self($parsed->owner, $parsed->name);
    }

    public function __toString(): string
    {
        return $this->owner.'/'.$this->name;
    }
}
