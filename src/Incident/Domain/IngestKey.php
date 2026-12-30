<?php

declare(strict_types=1);

namespace App\Incident\Domain;

use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;

/**
 * Agregado raíz: la clave de envío activa de un proyecto. Hay una como máximo.
 *
 * No es `final`: Doctrine genera proxies que extienden la entidad.
 */
class IngestKey
{
    private function __construct(
        private IngestKeyId $id,
        private OrganizationId $organizationId,
        private ProjectId $projectId,
        private string $hash,
        private string $hint,
        private \DateTimeImmutable $issuedAt,
    ) {
    }

    public static function issue(
        IngestKeyId $id,
        OrganizationId $organizationId,
        ProjectId $projectId,
        IngestKeySecret $secret,
        \DateTimeImmutable $issuedAt,
    ): self {
        return new self($id, $organizationId, $projectId, $secret->hash(), $secret->hint(), $issuedAt);
    }

    /** Sustituye el secreto: el anterior deja de valer. */
    public function rotate(IngestKeySecret $secret, \DateTimeImmutable $issuedAt): void
    {
        $this->hash = $secret->hash();
        $this->hint = $secret->hint();
        $this->issuedAt = $issuedAt;
    }

    public function id(): IngestKeyId
    {
        return $this->id;
    }

    public function organizationId(): OrganizationId
    {
        return $this->organizationId;
    }

    public function projectId(): ProjectId
    {
        return $this->projectId;
    }

    public function hash(): string
    {
        return $this->hash;
    }

    public function hint(): string
    {
        return $this->hint;
    }

    public function issuedAt(): \DateTimeImmutable
    {
        return $this->issuedAt;
    }
}
