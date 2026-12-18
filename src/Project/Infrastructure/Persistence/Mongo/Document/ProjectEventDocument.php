<?php

declare(strict_types=1);

namespace App\Project\Infrastructure\Persistence\Mongo\Document;

/**
 * Modelo de persistencia de MongoDB (mapeado por XML). Se mantiene separado del objeto de dominio
 * ProjectEvent para que el esquema documental pueda evolucionar sin tocar el dominio.
 */
class ProjectEventDocument
{
    public ?string $id = null;

    /**
     * @param array<string, scalar|null> $payload
     */
    public function __construct(
        public string $organizationId,
        public string $projectId,
        public string $type,
        public array $payload,
        public \DateTimeImmutable $occurredAt,
    ) {
    }
}
