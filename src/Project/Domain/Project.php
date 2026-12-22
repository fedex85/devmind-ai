<?php

declare(strict_types=1);

namespace App\Project\Domain;

use App\Organization\Domain\OrganizationId;
use App\Shared\Domain\GitHubRepositoryUrl;

/**
 * Agregado raíz. Referencia a su organización solo por identificador (sin asociación ORM):
 * cada agregado es su propio límite de consistencia.
 *
 * No es `final`: Doctrine genera proxies (objetos diferidos) que extienden la entidad.
 */
class Project
{
    private const NAME_MAX_LENGTH = 120;
    private const URL_MAX_LENGTH = 255;

    private function __construct(
        private ProjectId $id,
        private OrganizationId $organizationId,
        private string $name,
        private string $repositoryUrl,
        private \DateTimeImmutable $createdAt,
    ) {
    }

    public static function register(
        ProjectId $id,
        OrganizationId $organizationId,
        string $name,
        string $repositoryUrl,
        \DateTimeImmutable $createdAt,
    ): self {
        $name = trim($name);
        if ('' === $name || mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw new \InvalidArgumentException(\sprintf('El nombre del proyecto debe tener entre 1 y %d caracteres.', self::NAME_MAX_LENGTH));
        }

        return new self($id, $organizationId, $name, self::assertSafeRepositoryUrl(trim($repositoryUrl)), $createdAt);
    }

    public function id(): ProjectId
    {
        return $this->id;
    }

    public function organizationId(): OrganizationId
    {
        return $this->organizationId;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function repositoryUrl(): string
    {
        return $this->repositoryUrl;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Solo https y sin credenciales embebidas: evita enviar tokens a registros/logs y esquemas peligrosos (OWASP A02/A10).
     */
    private static function assertSafeRepositoryUrl(string $url): string
    {
        $parts = false === filter_var($url, \FILTER_VALIDATE_URL) || \strlen($url) > self::URL_MAX_LENGTH
            ? false
            : parse_url($url);

        if (
            false === $parts
            || 'https' !== ($parts['scheme'] ?? null)
            || '' === ($parts['host'] ?? '')
            || isset($parts['user'])
            || isset($parts['pass'])
        ) {
            throw new \InvalidArgumentException('La URL del repositorio debe ser https, válida, de hasta 255 caracteres y sin credenciales.');
        }

        // Solo se registra lo que se puede sincronizar (hoy, GitHub).
        if (null === GitHubRepositoryUrl::tryParse($url)) {
            throw new \InvalidArgumentException('Solo se admiten repositorios de GitHub con una URL como https://github.com/propietario/repositorio.');
        }

        return $url;
    }
}
