<?php

declare(strict_types=1);

namespace App\Project\Application;

use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Project\Domain\ProjectEvent;

/**
 * Lectura (CQRS) que alimenta el dashboard de una organización: cifras y actividad reciente.
 */
final readonly class OrganizationDashboard
{
    /**
     * @param array<string, int> $membersByRole  miembros por rol (clave: valor del rol), con todos los roles presentes
     * @param list<ProjectEvent> $recentActivity más recientes primero
     */
    public function __construct(
        public OrganizationId $organizationId,
        public string $organizationName,
        public Role $actorRole,
        public int $projectCount,
        public array $membersByRole,
        public array $recentActivity,
    ) {
    }
}
