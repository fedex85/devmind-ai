<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine;

use App\Shared\Domain\Uuid;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidFormat;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\GuidType;

/**
 * Tipo DBAL base que guarda un identificador del dominio (objeto valor) como UUID nativo de PostgreSQL.
 * Así las entidades de dominio exponen OrganizationId/ProjectId y no strings, sin atributos de Doctrine.
 */
abstract class UuidIdType extends GuidType
{
    /**
     * @return class-string<Uuid>
     */
    abstract protected function idClass(): string;

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        $class = $this->idClass();
        if (!$value instanceof $class) {
            throw InvalidType::new($value, static::class, ['null', $class]);
        }

        return $value->value;
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?Uuid
    {
        if (null === $value || '' === $value) {
            return null;
        }

        $class = $this->idClass();
        if ($value instanceof $class) {
            return $value;
        }

        if (!\is_string($value)) {
            throw InvalidType::new($value, static::class, ['null', 'string', $class]);
        }

        try {
            return $class::fromString($value);
        } catch (\InvalidArgumentException $exception) {
            throw InvalidFormat::new($value, static::class, 'uuid', $exception);
        }
    }
}
