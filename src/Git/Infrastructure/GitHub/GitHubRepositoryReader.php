<?php

declare(strict_types=1);

namespace App\Git\Infrastructure\GitHub;

use App\Git\Domain\Branch;
use App\Git\Domain\BranchKind;
use App\Git\Domain\CommitSummary;
use App\Git\Domain\RepositoryReader;
use App\Git\Domain\RepositoryRef;
use App\Git\Domain\Tag;

/**
 * Lee ramas, tags y commits de un repositorio público con la API REST de GitHub, sin autenticar.
 *
 * Solo se pide la primera página (100 elementos): un repositorio con más ramas o tags se muestra truncado.
 */
final readonly class GitHubRepositoryReader implements RepositoryReader
{
    private const PER_PAGE_MAX = 100;
    private const MESSAGE_MAX_LENGTH = 200;

    public function __construct(private GitHubApi $api)
    {
    }

    public function branches(RepositoryRef $ref): array
    {
        return array_map(
            static fn (array $item): Branch => new Branch(
                GitHubJson::string($item, 'name'),
                BranchKind::classify(GitHubJson::string($item, 'name')),
                GitHubJson::string(GitHubJson::map($item, 'commit'), 'sha'),
            ),
            $this->list($ref, 'branches', self::PER_PAGE_MAX),
        );
    }

    public function tags(RepositoryRef $ref): array
    {
        return array_map(
            static fn (array $item): Tag => new Tag(
                GitHubJson::string($item, 'name'),
                GitHubJson::string(GitHubJson::map($item, 'commit'), 'sha'),
            ),
            $this->list($ref, 'tags', self::PER_PAGE_MAX),
        );
    }

    public function recentCommits(RepositoryRef $ref, int $limit): array
    {
        if ($limit < 1) {
            return [];
        }

        return array_map(
            static function (array $item): CommitSummary {
                $commit = GitHubJson::map($item, 'commit');
                $author = $commit['author'] ?? null;
                $authorName = \is_array($author) && \is_string($author['name'] ?? null) ? $author['name'] : '';

                return new CommitSummary(
                    GitHubJson::string($item, 'sha'),
                    $authorName,
                    self::firstLine(GitHubJson::string($commit, 'message')),
                    GitHubJson::date(GitHubJson::string(GitHubJson::map($commit, 'committer'), 'date')),
                );
            },
            $this->list($ref, 'commits', min($limit, self::PER_PAGE_MAX)),
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function list(RepositoryRef $ref, string $resource, int $perPage): array
    {
        return GitHubJson::objects($this->api->get($ref, $resource, ['per_page' => $perPage], emptyOnConflict: 'commits' === $resource));
    }

    private static function firstLine(string $message): string
    {
        return mb_substr(trim(explode("\n", $message)[0]), 0, self::MESSAGE_MAX_LENGTH);
    }
}
