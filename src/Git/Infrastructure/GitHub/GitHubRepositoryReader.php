<?php

declare(strict_types=1);

namespace App\Git\Infrastructure\GitHub;

use App\Git\Domain\Branch;
use App\Git\Domain\BranchKind;
use App\Git\Domain\CommitSummary;
use App\Git\Domain\RepositoryNotFound;
use App\Git\Domain\RepositoryReader;
use App\Git\Domain\RepositoryRef;
use App\Git\Domain\RepositoryUnavailable;
use App\Git\Domain\Tag;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Lee ramas, tags y commits de un repositorio público con la API REST de GitHub, sin autenticar.
 *
 * Solo se pide la primera página (100 elementos): un repositorio con más ramas o tags se muestra truncado.
 */
final readonly class GitHubRepositoryReader implements RepositoryReader
{
    private const API = 'https://api.github.com';
    private const PER_PAGE_MAX = 100;
    private const MESSAGE_MAX_LENGTH = 200;

    public function __construct(private HttpClientInterface $http)
    {
    }

    public function branches(RepositoryRef $ref): array
    {
        return array_map(
            static fn (array $item): Branch => new Branch(
                self::string($item, 'name'),
                BranchKind::classify(self::string($item, 'name')),
                self::string(self::map($item, 'commit'), 'sha'),
            ),
            $this->list($ref, 'branches', self::PER_PAGE_MAX),
        );
    }

    public function tags(RepositoryRef $ref): array
    {
        return array_map(
            static fn (array $item): Tag => new Tag(
                self::string($item, 'name'),
                self::string(self::map($item, 'commit'), 'sha'),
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
                $commit = self::map($item, 'commit');
                $author = $commit['author'] ?? null;
                $authorName = \is_array($author) && \is_string($author['name'] ?? null) ? $author['name'] : '';

                return new CommitSummary(
                    self::string($item, 'sha'),
                    $authorName,
                    self::firstLine(self::string($commit, 'message')),
                    self::date(self::string(self::map($commit, 'committer'), 'date')),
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
        $url = \sprintf('%s/repos/%s/%s/%s', self::API, rawurlencode($ref->owner), rawurlencode($ref->name), $resource);

        try {
            $response = $this->http->request('GET', $url, [
                'query' => ['per_page' => $perPage],
                'headers' => [
                    'Accept' => 'application/vnd.github+json',
                    'X-GitHub-Api-Version' => '2022-11-28',
                    'User-Agent' => 'devmind-ai',
                ],
                'timeout' => 10,
                'max_duration' => 20,
            ]);

            $status = $response->getStatusCode();
            $headers = $response->getHeaders(false);

            // GitHub responde 409 al pedir los commits de un repositorio vacío.
            if (409 === $status && 'commits' === $resource) {
                return [];
            }

            if (404 === $status) {
                throw RepositoryNotFound::create();
            }

            if (429 === $status || (403 === $status && (isset($headers['retry-after']) || '0' === ($headers['x-ratelimit-remaining'][0] ?? null)))) {
                throw RepositoryUnavailable::rateLimited();
            }

            if (200 !== $status) {
                throw RepositoryUnavailable::create();
            }

            $items = $response->toArray(false);
        } catch (ExceptionInterface) {
            // Transporte caído o cuerpo ilegible (ambos son ExceptionInterface): no se propaga nada del fallo original.
            throw RepositoryUnavailable::create();
        }

        if (!array_is_list($items)) {
            throw RepositoryUnavailable::create();
        }

        foreach ($items as $item) {
            if (!\is_array($item)) {
                throw RepositoryUnavailable::create();
            }
        }

        /** @var list<array<string, mixed>> $items */
        return $items;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function string(array $data, string $key): string
    {
        $value = $data[$key] ?? null;

        return \is_string($value) ? $value : throw RepositoryUnavailable::create();
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private static function map(array $data, string $key): array
    {
        $value = $data[$key] ?? null;

        if (!\is_array($value)) {
            throw RepositoryUnavailable::create();
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    private static function date(string $value): \DateTimeImmutable
    {
        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            throw RepositoryUnavailable::create();
        }
    }

    private static function firstLine(string $message): string
    {
        $line = trim(explode("\n", $message)[0]);

        return mb_substr($line, 0, self::MESSAGE_MAX_LENGTH);
    }
}
