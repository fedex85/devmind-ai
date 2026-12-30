<?php

declare(strict_types=1);

namespace App\Review\Application;

use App\Git\Domain\PullRequest;
use App\Git\Domain\RepositoryRef;
use App\Project\Domain\Project;

/**
 * Lectura (CQRS) para la lista de pull requests. Si `error` no es nulo, no se pudo leer el repositorio.
 */
final readonly class PullRequestListView
{
    /**
     * @param list<PullRequest> $pullRequests los actualizados más recientemente primero
     * @param bool              $truncated    la lista está llena: puede haber más
     */
    public function __construct(
        public Project $project,
        public ?RepositoryRef $repository,
        public array $pullRequests,
        public bool $truncated,
        public ?string $error,
    ) {
    }
}
