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

    public function save(Organization $organization): void
    {
        $this->organizations[$organization->id()->value] = $organization;
    }

    public function ofId(OrganizationId $id): ?Organization
    {
        return $this->organizations[$id->value] ?? null;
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
