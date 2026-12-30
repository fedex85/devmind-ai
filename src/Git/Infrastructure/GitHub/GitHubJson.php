<?php

declare(strict_types=1);

namespace App\Git\Infrastructure\GitHub;

use App\Git\Domain\RepositoryUnavailable;

/**
 * Lectura estricta de las respuestas de GitHub: si algo no tiene la forma esperada, el repositorio no está disponible.
 */
final class GitHubJson
{
    private function __construct()
    {
    }

    /**
     * @param array<array-key, mixed> $items
     *
     * @return list<array<string, mixed>>
     */
    public static function objects(array $items): array
    {
        if (!array_is_list($items)) {
            throw RepositoryUnavailable::create();
        }

        foreach ($items as $item) {
            if (!\is_array($item)) {
                throw RepositoryUnavailable::create();
            }
        }

        /** @var list<array<string, mixed>> $items */
        return $items;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function string(array $data, string $key): string
    {
        $value = $data[$key] ?? null;

        return \is_string($value) ? $value : throw RepositoryUnavailable::create();
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public static function map(array $data, string $key): array
    {
        $value = $data[$key] ?? null;

        if (!\is_array($value)) {
            throw RepositoryUnavailable::create();
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    public static function date(string $value): \DateTimeImmutable
    {
        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            throw RepositoryUnavailable::create();
        }
    }
}
