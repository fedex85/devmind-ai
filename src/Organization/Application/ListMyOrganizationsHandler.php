<?php

declare(strict_types=1);

namespace App\Organization\Application;

use App\Identity\Domain\UserId;
use App\Organization\Domain\MembershipRepository;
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
        $summaries = [];
        foreach ($this->memberships->forUser(UserId::fromString($query->userId)) as $membership) {
            $organization = $this->organizations->ofId($membership->organizationId());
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
