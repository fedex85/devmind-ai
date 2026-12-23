<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Única definición de qué es una URL de repositorio de GitHub. La usan Project (al registrar)
 * y Git (al sincronizar), que no pueden depender el uno del otro en ambos sentidos.
 */
final readonly class GitHubRepositoryUrl
{
    private function __construct(
        public string $owner,
        public string $name,
    ) {
    }

    public static function tryParse(string $url): ?self
    {
        $matched = 1 === preg_match('~^https://(?i:github\.com)/([A-Za-z0-9_.-]+)/([A-Za-z0-9_.-]+?)(?:\.git)?/?$~', trim($url), $parts);

        if (!$matched || self::isRelative($parts[1]) || self::isRelative($parts[2])) {
            return null;
        }

        return new self($parts[1], $parts[2]);
    }

    private static function isRelative(string $segment): bool
    {
        return '.' === $segment || '..' === $segment;
    }
}
