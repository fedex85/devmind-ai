<?php

declare(strict_types=1);

namespace App\Organization\Application;

use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;

/**
 * Vista de lectura de una organización a la que pertenece un usuario, con el rol que tiene en ella.
 */
final readonly class OrganizationSummary
{
    public function __construct(
        public OrganizationId $id,
        public string $name,
        public string $slug,
        public Role $role,
    ) {
    }
}
