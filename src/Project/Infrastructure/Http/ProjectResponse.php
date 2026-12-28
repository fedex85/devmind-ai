<?php

declare(strict_types=1);

namespace App\Project\Infrastructure\Http;

use App\Project\Domain\Project;

final class ProjectResponse
{
    private function __construct()
    {
    }

    /**
     * @return array{id: string, name: string, repositoryUrl: string, createdAt: string}
     */
    public static function from(Project $project): array
    {
        return [
            'id' => $project->id()->value,
            'name' => $project->name(),
            'repositoryUrl' => $project->repositoryUrl(),
            'createdAt' => $project->createdAt()->format(\DATE_ATOM),
        ];
    }
}
