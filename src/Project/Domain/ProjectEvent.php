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
}
