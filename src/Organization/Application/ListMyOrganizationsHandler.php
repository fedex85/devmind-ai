<?php

declare(strict_types=1);

namespace App\Organization\Application;

use App\Identity\Domain\UserId;
use App\Organization\Domain\Membership;
use App\Organization\Domain\MembershipRepository;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\OrganizationRepository;

/**
 * Lista las organizaciones del propio usuario. No necesita permiso: solo expone sus pertenencias.
 */
final readonly class ListMyOrganizationsHandler
{
    public function __construct(
        private MembershipRepository $memberships,
        private OrganizationRepository $organizations,
    ) {
    }

    /**
     * @return list<OrganizationSummary> ordenadas por nombre
     */
    public function __invoke(ListMyOrganizationsQuery $query): array
    {
        $memberships = $this->memberships->forUser(UserId::fromString($query->userId));
        $organizations = $this->organizations->ofIds(array_map(static fn (Membership $membership): OrganizationId => $membership->organizationId(), $memberships));

        $summaries = [];
        foreach ($memberships as $membership) {
            $organization = $organizations[$membership->organizationId()->value] ?? null;
            if (null === $organization) {
                // Sin claves foráneas entre agregados, una pertenencia huérfana se ignora en vez de romper la lista.
                continue;
            }

            $summaries[] = new OrganizationSummary(
                $organization->id(),
                $organization->name(),
                $organization->slug(),
                $membership->role(),
            );
        }

        usort($summaries, static fn (OrganizationSummary $a, OrganizationSummary $b): int => strcasecmp($a->name, $b->name));

        return $summaries;
    }
}
