<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Identificador UUID tipado. Cada agregado define su propio tipo (OrganizationId, ProjectId...)
 * para que el compilador impida mezclar identificadores de agregados distintos.
 */
abstract readonly class Uuid implements \Stringable
{
    private const PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    final protected function __construct(public string $value)
    {
    }

    public static function generate(): static
    {
        $bytes = random_bytes(16);
        $bytes[6] = \chr(\ord($bytes[6]) & 0x0F | 0x40);
        $bytes[8] = \chr(\ord($bytes[8]) & 0x3F | 0x80);
        $hex = bin2hex($bytes);

        return new static(\sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12),
        ));
    }

    public static function fromString(string $value): static
    {
        $normalized = strtolower(trim($value));

        if (1 !== preg_match(self::PATTERN, $normalized)) {
            throw new \InvalidArgumentException('El identificador no es un UUID válido.');
        }

        return new static($normalized);
    }

    public function equals(self $other): bool
    {
        return static::class === $other::class && $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
