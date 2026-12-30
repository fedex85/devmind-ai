<?php

declare(strict_types=1);

namespace App\Git\Infrastructure\GitHub;

use App\Git\Domain\PullRequest;
use App\Git\Domain\PullRequestReader;
use App\Git\Domain\RepositoryRef;
use App\Git\Domain\RepositoryUnavailable;

final readonly class GitHubPullRequestReader implements PullRequestReader
{
    private const TITLE_MAX_LENGTH = 200;

    public function __construct(private GitHubApi $api)
    {
    }

    public function open(RepositoryRef $ref): array
    {
        $items = $this->api->get($ref, 'pulls', ['state' => 'open', 'sort' => 'updated', 'direction' => 'desc', 'per_page' => self::MAX]);

        return array_map(
            static function (array $item) use ($ref): PullRequest {
                $number = $item['number'] ?? null;
                $author = $item['user'] ?? null;
                $head = GitHubJson::map($item, 'head');

                return new PullRequest(
                    \is_int($number) ? $number : throw RepositoryUnavailable::create(),
                    mb_substr(GitHubJson::string($item, 'title'), 0, self::TITLE_MAX_LENGTH),
                    // GitHub envía null si la cuenta se borró.
                    \is_array($author) && \is_string($author['login'] ?? null) ? $author['login'] : '',
                    self::branch($ref, $head),
                    GitHubJson::string($head, 'sha'),
                    GitHubJson::string(GitHubJson::map($item, 'base'), 'ref'),
                    true === ($item['draft'] ?? false),
                    GitHubJson::date(GitHubJson::string($item, 'updated_at')),
                );
            },
            GitHubJson::objects($items),
        );
    }

    /**
     * La etiqueta de GitHub es `propietario:rama`; el propietario solo interesa si es otro.
     *
     * @param array<string, mixed> $head
     */
    private static function branch(RepositoryRef $ref, array $head): string
    {
        $branch = GitHubJson::string($head, 'ref');
        $label = $head['label'] ?? null;

        return \is_string($label) && 0 !== strcasecmp($label, $ref->owner.':'.$branch) ? $label : $branch;
    }
}
