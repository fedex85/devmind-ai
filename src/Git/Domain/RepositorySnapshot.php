<?php

declare(strict_types=1);

namespace App\Git\Domain;

use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;

/**
 * Foto de lo que se sabe de un repositorio remoto: una por proyecto y organización.
 *
 * `syncedAt` es la fecha del último intento terminado, correcto o fallido. Una foto `failed` o `pending`
 * puede conservar los datos de la última sincronización correcta con `withPreviousData()`, para que un
 * fallo pasajero no deje vacía la página del proyecto.
 *
 * `requestedAt` solo lo lleva una foto `pending`: permite saber si la sincronización sigue en curso o si
 * se ha quedado atascada (worker caído) y puede volver a pedirse.
 */
final readonly class RepositorySnapshot
{
    /** Pasado este tiempo, una sincronización pendiente se considera atascada. */
    private const IN_PROGRESS_FOR = '+5 minutes';

    /**
     * @param list<Branch>        $branches
     * @param list<Tag>           $tags
     * @param list<CommitSummary> $commits
     */
    public function __construct(
        public OrganizationId $organizationId,
        public ProjectId $projectId,
        public SyncStatus $status,
        public array $branches,
        public array $tags,
        public array $commits,
        public ?\DateTimeImmutable $syncedAt,
        public ?string $error,
        public ?\DateTimeImmutable $requestedAt = null,
    ) {
    }

    public static function pending(OrganizationId $organizationId, ProjectId $projectId, ?\DateTimeImmutable $requestedAt = null): self
    {
        return new self($organizationId, $projectId, SyncStatus::Pending, [], [], [], null, null, $requestedAt);
    }

    /**
     * @param list<Branch>        $branches
     * @param list<Tag>           $tags
     * @param list<CommitSummary> $commits
     */
    public static function synced(
        OrganizationId $organizationId,
        ProjectId $projectId,
        array $branches,
        array $tags,
        array $commits,
        \DateTimeImmutable $syncedAt,
    ): self {
        return new self($organizationId, $projectId, SyncStatus::Synced, $branches, $tags, $commits, $syncedAt, null);
    }

    /**
     * @param string $error mensaje del dominio, escrito para el usuario
     */
    public static function failed(OrganizationId $organizationId, ProjectId $projectId, string $error, \DateTimeImmutable $failedAt): self
    {
        return new self($organizationId, $projectId, SyncStatus::Failed, [], [], [], $failedAt, $error);
    }

    /**
     * Conserva las ramas, tags y commits de la foto anterior en una foto `pending` o `failed`.
     * Una sincronización correcta (`synced`) nunca los recupera: un repositorio que ahora está vacío debe verse vacío.
     *
     * @throws \InvalidArgumentException si la foto anterior es de otro proyecto u otra organización
     */
    public function withPreviousData(?self $previous): self
    {
        if (null === $previous || SyncStatus::Synced === $this->status) {
            return $this;
        }

        if (!$previous->organizationId->equals($this->organizationId) || !$previous->projectId->equals($this->projectId)) {
            throw new \InvalidArgumentException('La foto anterior pertenece a otro proyecto u otra organización.');
        }

        return new self(
            $this->organizationId,
            $this->projectId,
            $this->status,
            $previous->branches,
            $previous->tags,
            $previous->commits,
            $this->syncedAt ?? $previous->syncedAt,
            $this->error,
            $this->requestedAt,
        );
    }

    public function isSyncInProgress(\DateTimeImmutable $now): bool
    {
        return SyncStatus::Pending === $this->status
            && null !== $this->requestedAt
            && $now < $this->requestedAt->modify(self::IN_PROGRESS_FOR);
    }
}
