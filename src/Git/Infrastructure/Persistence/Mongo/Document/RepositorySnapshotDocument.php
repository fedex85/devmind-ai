<?php

declare(strict_types=1);

namespace App\Git\Infrastructure\Persistence\Mongo\Document;

/**
 * Modelo de persistencia de MongoDB (mapeado por XML), separado de RepositorySnapshot para que el esquema
 * documental pueda evolucionar sin tocar el dominio. Los commits, ramas y tags van embebidos; las fechas
 * de los commits se guardan como texto ISO 8601 (DATE_ATOM).
 */
class RepositorySnapshotDocument
{
    public ?string $id = null;

    public string $status = 'pending';

    /** @var list<array{name: string, kind: string, headSha: string}> */
    public array $branches = [];

    /** @var list<array{name: string, sha: string}> */
    public array $tags = [];

    /** @var list<array{sha: string, authorName: string, message: string, committedAt: string}> */
    public array $commits = [];

    public ?\DateTimeImmutable $syncedAt = null;

    public ?string $error = null;

    public ?\DateTimeImmutable $requestedAt = null;

    public function __construct(
        public string $organizationId,
        public string $projectId,
    ) {
    }
}
