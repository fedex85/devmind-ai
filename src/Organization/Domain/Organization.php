<?php

declare(strict_types=1);

namespace App\Organization\Domain;

/**
 * Agregado raíz y unidad de multitenancia: todo dato de negocio pertenece a una organización.
 *
 * No es `final`: Doctrine genera proxies (objetos diferidos) que extienden la entidad.
 */
class Organization
{
    private const NAME_MAX_LENGTH = 120;
    private const SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    private function __construct(
        private OrganizationId $id,
        private string $name,
        private string $slug,
        private \DateTimeImmutable $createdAt,
    ) {
    }

    public static function create(OrganizationId $id, string $name, string $slug, \DateTimeImmutable $createdAt): self
    {
        $name = trim($name);
        if ('' === $name || mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw new \InvalidArgumentException(\sprintf('El nombre de la organización debe tener entre 1 y %d caracteres.', self::NAME_MAX_LENGTH));
        }

        if (\strlen($slug) < 3 || \strlen($slug) > 63 || 1 !== preg_match(self::SLUG_PATTERN, $slug)) {
            throw new \InvalidArgumentException('El slug debe tener entre 3 y 63 caracteres, en minúsculas, números y guiones simples.');
        }

        return new self($id, $name, $slug, $createdAt);
    }

    public function id(): OrganizationId
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function slug(): string
    {
        return $this->slug;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
