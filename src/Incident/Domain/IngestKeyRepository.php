<?php

declare(strict_types=1);

namespace App\Incident\Domain;

use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;

/**
 * Puerto de salida de persistencia de claves de envío (PostgreSQL).
 */
interface IngestKeyRepository
{
    public function save(IngestKey $key): void;

    public function remove(IngestKey $key): void;

    public function ofProject(OrganizationId $organizationId, ProjectId $projectId): ?IngestKey;

    /**
     * La única lectura sin organización: es la clave la que dice de qué organización y proyecto se trata.
     */
    public function ofSecret(IngestKeySecret $secret): ?IngestKey;
}
