<?php

declare(strict_types=1);

namespace App\Git\Domain;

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
        $matched = 1 === preg_match('~^https://(?i:github\.com)/([A-Za-z0-9_.-]+)/([A-Za-z0-9_.-]+?)(?:\.git)?/?$~', trim($url), $parts);

        if (!$matched || self::isRelative($parts[1]) || self::isRelative($parts[2])) {
            throw UnsupportedRepository::create();
        }

        return new self($parts[1], $parts[2]);
    }

    public function __toString(): string
    {
        return $this->owner.'/'.$this->name;
    }

    private static function isRelative(string $segment): bool
    {
        return '.' === $segment || '..' === $segment;
    }
}
