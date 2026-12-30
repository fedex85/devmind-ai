<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Incident\Domain\IngestKey;
use App\Incident\Domain\IngestKeyRepository;
use App\Incident\Domain\IngestKeySecret;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;

final class InMemoryIngestKeyRepository implements IngestKeyRepository
{
    /** @var array<string, IngestKey> */
    private array $keys = [];

    public function save(IngestKey $key): void
    {
        $this->keys[$key->id()->value] = $key;
    }

    public function remove(IngestKey $key): void
    {
        unset($this->keys[$key->id()->value]);
    }

    public function ofProject(OrganizationId $organizationId, ProjectId $projectId): ?IngestKey
    {
        foreach ($this->keys as $key) {
            if ($key->organizationId()->equals($organizationId) && $key->projectId()->equals($projectId)) {
                return $key;
            }
        }

        return null;
    }

    public function ofSecret(IngestKeySecret $secret): ?IngestKey
    {
        foreach ($this->keys as $key) {
            if ($key->hash() === $secret->hash()) {
                return $key;
            }
        }

        return null;
    }
}
