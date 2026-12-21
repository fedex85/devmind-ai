<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Git\Domain\Branch;
use App\Git\Domain\CommitSummary;
use App\Git\Domain\RepositoryReader;
use App\Git\Domain\RepositoryRef;
use App\Git\Domain\Tag;

/**
 * Lector de repositorios para pruebas: devuelve lo que se le configure o lanza el fallo indicado.
 */
final class FakeRepositoryReader implements RepositoryReader
{
    /** @var list<Branch> */
    public array $branches = [];

    /** @var list<Tag> */
    public array $tags = [];

    /** @var list<CommitSummary> */
    public array $commits = [];

    public ?\Throwable $failure = null;

    /** @var list<string> */
    public array $requestedRefs = [];

    public ?int $requestedLimit = null;

    public function branches(RepositoryRef $ref): array
    {
        $this->read($ref);

        return $this->branches;
    }

    public function tags(RepositoryRef $ref): array
    {
        $this->read($ref);

        return $this->tags;
    }

    public function recentCommits(RepositoryRef $ref, int $limit): array
    {
        $this->read($ref);
        $this->requestedLimit = $limit;

        return \array_slice($this->commits, 0, max(0, $limit));
    }

    private function read(RepositoryRef $ref): void
    {
        $this->requestedRefs[] = (string) $ref;

        if (null !== $this->failure) {
            throw $this->failure;
        }
    }
}
