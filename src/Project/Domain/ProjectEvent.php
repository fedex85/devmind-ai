<?php

declare(strict_types=1);

namespace App\Project\Domain;

use App\Identity\Domain\UserId;
use App\Organization\Domain\OrganizationId;

/**
 * Hecho inmutable ocurrido en un proyecto. Es un dato documental y de volumen creciente: va a MongoDB.
 */
final readonly class ProjectEvent
{
    public const REGISTERED = 'project.registered';
    public const REPOSITORY_SYNCED = 'repository.synced';
    public const REPOSITORY_SYNC_FAILED = 'repository.sync_failed';

    /**
     * @param array<string, scalar|null> $payload
     */
    public function __construct(
        public OrganizationId $organizationId,
        public ProjectId $projectId,
        public string $type,
        public array $payload,
        public \DateTimeImmutable $occurredAt,
    ) {
    }

    public static function registered(Project $project, UserId $actor, \DateTimeImmutable $occurredAt): self
    {
        return new self(
            $project->organizationId(),
            $project->id(),
            self::REGISTERED,
            [
                'name' => $project->name(),
                'repositoryUrl' => $project->repositoryUrl(),
                'registeredBy' => $actor->value,
            ],
            $occurredAt,
        );
    }

    public static function repositorySynced(
        Project $project,
        int $branches,
        int $tags,
        int $commits,
        UserId $requestedBy,
        \DateTimeImmutable $occurredAt,
    ): self {
        return new self(
            $project->organizationId(),
            $project->id(),
            self::REPOSITORY_SYNCED,
            [
                'name' => $project->name(),
                'branches' => $branches,
                'tags' => $tags,
                'commits' => $commits,
                'requestedBy' => $requestedBy->value,
            ],
            $occurredAt,
        );
    }

    /**
     * @param string $error mensaje del dominio, escrito para el usuario: nunca el detalle técnico del fallo
     */
    public static function repositorySyncFailed(Project $project, string $error, UserId $requestedBy, \DateTimeImmutable $occurredAt): self
    {
        return new self(
            $project->organizationId(),
            $project->id(),
            self::REPOSITORY_SYNC_FAILED,
            [
                'name' => $project->name(),
                'error' => $error,
                'requestedBy' => $requestedBy->value,
            ],
            $occurredAt,
        );
    }
}
