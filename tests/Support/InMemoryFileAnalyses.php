<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Analysis\Domain\FileAnalyses;
use App\Analysis\Domain\FileAnalysis;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;

final class InMemoryFileAnalyses implements FileAnalyses
{
    /** @var array<string, FileAnalysis> */
    private array $analyses = [];

    public function save(FileAnalysis $analysis): void
    {
        $this->analyses[$analysis->organizationId->value.'|'.$analysis->projectId->value.'|'.$analysis->path] = $analysis;
    }

    public function ofPath(OrganizationId $organizationId, ProjectId $projectId, string $path): ?FileAnalysis
    {
        return $this->analyses[$organizationId->value.'|'.$projectId->value.'|'.$path] ?? null;
    }

    public function ofProject(OrganizationId $organizationId, ProjectId $projectId): array
    {
        $found = array_values(array_filter(
            $this->analyses,
            static fn (FileAnalysis $a): bool => $a->organizationId->equals($organizationId) && $a->projectId->equals($projectId),
        ));
        usort($found, static fn (FileAnalysis $a, FileAnalysis $b): int => strcmp($a->path, $b->path));

        return $found;
    }

    public function ofOrganization(OrganizationId $organizationId): array
    {
        return array_values(array_filter(
            $this->analyses,
            static fn (FileAnalysis $a): bool => $a->organizationId->equals($organizationId),
        ));
    }
}
