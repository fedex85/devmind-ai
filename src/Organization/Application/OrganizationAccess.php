<?php

declare(strict_types=1);

namespace App\Organization\Application;

use App\Identity\Domain\UserId;
use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\MembershipRepository;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;

/**
 * Punto único de autorización de los casos de uso: deniega por defecto. Un no miembro y un miembro
 * sin permiso reciben la misma excepción.
 */
final readonly class OrganizationAccess
{
    public function __construct(private MembershipRepository $memberships)
    {
    }

    public function assertCan(OrganizationId $organizationId, UserId $userId, Permission $permission): void
    {
        $membership = $this->memberships->ofUser($organizationId, $userId);

        if (null === $membership || !$membership->role()->can($permission)) {
            throw AccessDenied::create();
        }
    }
}
