<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Organization\Domain\Organization;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\OrganizationRepository;

final class InMemoryOrganizationRepository implements OrganizationRepository
{
    /** @var array<string, Organization> */
    private array $organizations = [];

    /** Cuántas veces se ha pedido uno solo: permite detectar consultas repetidas. */
    public int $singleLookups = 0;

    public function save(Organization $organization): void
    {
        $this->organizations[$organization->id()->value] = $organization;
    }

    public function ofId(OrganizationId $id): ?Organization
    {
        ++$this->singleLookups;

        return $this->organizations[$id->value] ?? null;
    }

    public function ofIds(array $ids): array
    {
        $found = [];
        foreach ($ids as $id) {
            if (isset($this->organizations[$id->value])) {
                $found[$id->value] = $this->organizations[$id->value];
            }
        }

        return $found;
    }

    public function ofSlug(string $slug): ?Organization
    {
        foreach ($this->organizations as $organization) {
            if ($organization->slug() === $slug) {
                return $organization;
            }
        }

        return null;
    }
}
