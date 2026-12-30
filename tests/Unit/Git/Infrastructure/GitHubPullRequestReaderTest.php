<?php

declare(strict_types=1);

namespace App\Tests\Unit\Git\Infrastructure;

use App\Git\Domain\PullRequest;
use App\Git\Domain\RepositoryNotFound;
use App\Git\Domain\RepositoryRef;
use App\Git\Domain\RepositoryUnavailable;
use App\Git\Infrastructure\GitHub\GitHubApi;
use App\Git\Infrastructure\GitHub\GitHubPullRequestReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GitHubPullRequestReaderTest extends TestCase
{
    #[Test]
    public function readsTheOpenPullRequestsLastUpdatedFirst(): void
    {
        $response = self::json([self::item()]);

        $pullRequests = $this->open($response);

        self::assertEquals(
            [new PullRequest(48, 'Añade descuentos', 'ana', 'feature/descuentos', 'abc123', 'develop', true, new \DateTimeImmutable('2026-12-30T10:00:00Z'))],
            $pullRequests,
        );
        self::assertSame('GET', $response->getRequestMethod());
        self::assertSame('https://api.github.com/repos/acme/billing-api/pulls?state=open&sort=updated&direction=desc&per_page=100', $response->getRequestUrl());
    }

    #[Test]
    public function aBranchOfAForkShowsWhoseItIs(): void
    {
        $fork = self::item(['head' => ['ref' => 'main', 'label' => 'luis:main', 'sha' => 'abc123']]);

        self::assertSame('luis:main', $this->open(self::json([$fork]))[0]->headBranch);
    }

    #[Test]
    public function theOwnerOfTheRepositoryIsComparedIgnoringCase(): void
    {
        $own = self::item(['head' => ['ref' => 'feature/x', 'label' => 'ACME:feature/x', 'sha' => 'abc123']]);

        self::assertSame('feature/x', $this->open(self::json([$own]))[0]->headBranch);
    }

    #[Test]
    public function aDeletedAuthorOrForkDoesNotBreakTheList(): void
    {
        $orphan = self::item(['user' => null, 'head' => ['ref' => 'feature/x', 'label' => null, 'sha' => 'abc123', 'repo' => null]]);

        $pullRequest = $this->open(self::json([$orphan]))[0];

        self::assertSame('', $pullRequest->authorName);
        self::assertSame('feature/x', $pullRequest->headBranch);
    }

    #[Test]
    public function aVeryLongTitleIsTruncated(): void
    {
        self::assertSame(200, mb_strlen($this->open(self::json([self::item(['title' => str_repeat('ñ', 300)])]))[0]->title));
    }

    #[Test]
    public function aRepositoryWithoutPullRequestsGivesAnEmptyList(): void
    {
        self::assertSame([], $this->open(self::json([])));
    }

    #[Test]
    #[DataProvider('malformed')]
    public function anUnexpectedAnswerIsAnUnavailableRepository(mixed $body): void
    {
        $this->expectException(RepositoryUnavailable::class);

        $this->open(self::json($body));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function malformed(): iterable
    {
        yield 'no es una lista' => [['message' => 'algo']];
        yield 'elemento que no es un objeto' => [['texto']];
        yield 'sin número' => [[self::item(['number' => null])]];
        yield 'número en texto' => [[self::item(['number' => '48'])]];
        yield 'sin rama' => [[self::item(['head' => null])]];
        yield 'fecha ilegible' => [[self::item(['updated_at' => 'ayer no'])]];
    }

    #[Test]
    public function anUnknownRepositoryIsNotFound(): void
    {
        $this->expectException(RepositoryNotFound::class);

        $this->open(new MockResponse('{}', ['http_code' => 404]));
    }

    /**
     * @return list<PullRequest>
     */
    private function open(MockResponse $response): array
    {
        return (new GitHubPullRequestReader(new GitHubApi(new MockHttpClient($response))))->open(RepositoryRef::fromUrl('https://github.com/acme/billing-api'));
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    private static function item(array $changes = []): array
    {
        return array_replace([
            'number' => 48,
            'title' => 'Añade descuentos',
            'draft' => true,
            'user' => ['login' => 'ana'],
            'head' => ['ref' => 'feature/descuentos', 'label' => 'acme:feature/descuentos', 'sha' => 'abc123'],
            'base' => ['ref' => 'develop'],
            'updated_at' => '2026-12-30T10:00:00Z',
        ], $changes);
    }

    private static function json(mixed $body): MockResponse
    {
        return new MockResponse(json_encode($body, \JSON_THROW_ON_ERROR));
    }
}
