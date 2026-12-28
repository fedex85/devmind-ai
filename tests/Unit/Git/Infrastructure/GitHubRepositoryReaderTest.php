<?php

declare(strict_types=1);

namespace App\Tests\Unit\Git\Infrastructure;

use App\Git\Domain\BranchKind;
use App\Git\Domain\RepositoryNotFound;
use App\Git\Domain\RepositoryRef;
use App\Git\Domain\RepositoryUnavailable;
use App\Git\Infrastructure\GitHub\GitHubApi;
use App\Git\Infrastructure\GitHub\GitHubRepositoryReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GitHubRepositoryReaderTest extends TestCase
{
    private RepositoryRef $ref;

    protected function setUp(): void
    {
        $this->ref = RepositoryRef::fromUrl('https://github.com/acme/billing-api');
    }

    #[Test]
    public function readsBranchesClassifyingThemWithGitFlow(): void
    {
        $response = self::json([
            ['name' => 'main', 'commit' => ['sha' => 'aaa111']],
            ['name' => 'feature/login', 'commit' => ['sha' => 'bbb222']],
            ['name' => 'dependabot/npm/x', 'commit' => ['sha' => 'ccc333']],
        ]);

        $branches = $this->reader($response)->branches($this->ref);

        self::assertCount(3, $branches);
        self::assertSame('main', $branches[0]->name);
        self::assertSame(BranchKind::Main, $branches[0]->kind);
        self::assertSame('aaa111', $branches[0]->headSha);
        self::assertSame(BranchKind::Feature, $branches[1]->kind);
        self::assertSame(BranchKind::Other, $branches[2]->kind);
        self::assertSame('GET', $response->getRequestMethod());
        self::assertSame('https://api.github.com/repos/acme/billing-api/branches?per_page=100', $response->getRequestUrl());
    }

    #[Test]
    public function readsTags(): void
    {
        $response = self::json([['name' => 'v1.0.0', 'commit' => ['sha' => 'ddd444']]]);

        $tags = $this->reader($response)->tags($this->ref);

        self::assertCount(1, $tags);
        self::assertSame('v1.0.0', $tags[0]->name);
        self::assertSame('ddd444', $tags[0]->sha);
        self::assertSame('https://api.github.com/repos/acme/billing-api/tags?per_page=100', $response->getRequestUrl());
    }

    #[Test]
    public function readsRecentCommitsKeepingOnlyTheFirstLineOfTheMessage(): void
    {
        $response = self::json([[
            'sha' => 'eee555',
            'commit' => [
                'author' => ['name' => 'Ana Pérez'],
                'committer' => ['date' => '2026-12-18T10:30:00Z'],
                'message' => "feat: añade login\n\nCuerpo largo con detalles internos",
            ],
        ]]);

        $commits = $this->reader($response)->recentCommits($this->ref, 30);

        self::assertCount(1, $commits);
        self::assertSame('eee555', $commits[0]->sha);
        self::assertSame('Ana Pérez', $commits[0]->authorName);
        self::assertSame('feat: añade login', $commits[0]->message);
        self::assertSame('2026-12-18T10:30:00+00:00', $commits[0]->committedAt->format(\DATE_ATOM));
        self::assertSame('https://api.github.com/repos/acme/billing-api/commits?per_page=30', $response->getRequestUrl());
    }

    #[Test]
    public function aVeryLongCommitLineIsTruncated(): void
    {
        $response = self::json([[
            'sha' => 'fff666',
            'commit' => ['author' => ['name' => 'Ana'], 'committer' => ['date' => '2026-12-18T10:30:00Z'], 'message' => str_repeat('a', 500)],
        ]]);

        $commits = $this->reader($response)->recentCommits($this->ref, 1);

        self::assertSame(200, mb_strlen($commits[0]->message));
    }

    #[Test]
    public function aNonPositiveLimitReturnsNothingWithoutCallingGitHub(): void
    {
        // MockHttpClient sin respuestas falla si se hace cualquier petición.
        $reader = new GitHubRepositoryReader(new GitHubApi(new MockHttpClient([])));

        self::assertSame([], $reader->recentCommits($this->ref, 0));
    }

    #[Test]
    public function theLimitIsCappedAtWhatGitHubAllowsPerPage(): void
    {
        $response = self::json([]);

        $this->reader($response)->recentCommits($this->ref, 5000);

        self::assertStringEndsWith('/commits?per_page=100', $response->getRequestUrl());
    }

    #[Test]
    public function sendsTheHeadersTheGitHubApiAsks(): void
    {
        $response = self::json([]);

        $this->reader($response)->branches($this->ref);

        self::assertSame('application/vnd.github+json', self::header($response, 'accept'));
        self::assertSame('2022-11-28', self::header($response, 'x-github-api-version'));
        self::assertNotEmpty(self::header($response, 'user-agent'));
        self::assertNull(self::header($response, 'authorization'));
    }

    #[Test]
    public function anEmptyRepositoryHasNoCommitsInsteadOfAnError(): void
    {
        $response = new MockResponse('{"message":"Git Repository is empty."}', ['http_code' => 409]);

        self::assertSame([], $this->reader($response)->recentCommits($this->ref, 30));
    }

    #[Test]
    public function aMissingRepositoryIsReportedAsNotFound(): void
    {
        $this->expectException(RepositoryNotFound::class);

        $this->reader(new MockResponse('{"message":"Not Found"}', ['http_code' => 404]))->branches($this->ref);
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function rateLimited(): iterable
    {
        yield '429' => [new MockResponse('{}', ['http_code' => 429])];
        yield '403 sin peticiones restantes' => [new MockResponse('{}', ['http_code' => 403, 'response_headers' => ['x-ratelimit-remaining: 0']])];
        yield '403 con retry-after' => [new MockResponse('{}', ['http_code' => 403, 'response_headers' => ['retry-after: 60']])];
    }

    #[Test]
    #[DataProvider('rateLimited')]
    public function theRateLimitIsReportedWithItsOwnMessage(MockResponse $response): void
    {
        try {
            $this->reader($response)->branches($this->ref);
            self::fail('Debía fallar por el límite de peticiones.');
        } catch (RepositoryUnavailable $error) {
            self::assertStringContainsString('límite', $error->getMessage());
        }
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function unavailable(): iterable
    {
        yield '500' => [new MockResponse('boom', ['http_code' => 500])];
        yield '403 sin más datos' => [new MockResponse('{}', ['http_code' => 403])];
        yield 'fallo de transporte' => [new MockResponse('', ['error' => 'connection refused'])];
        yield 'cuerpo que no es JSON' => [new MockResponse('<html>caído</html>')];
        yield 'JSON que no es una lista' => [new MockResponse('{"message":"algo"}')];
        yield 'elemento sin forma esperada' => [new MockResponse('[{"nombre":"main"}]')];
    }

    #[Test]
    #[DataProvider('unavailable')]
    public function anyOtherFailureIsReportedAsUnavailable(MockResponse $response): void
    {
        $this->expectException(RepositoryUnavailable::class);

        $this->reader($response)->branches($this->ref);
    }

    #[Test]
    public function aCommitWithAnInvalidDateIsReportedAsUnavailable(): void
    {
        $response = self::json([[
            'sha' => 'eee555',
            'commit' => ['author' => ['name' => 'Ana'], 'committer' => ['date' => 'ayer por la tarde'], 'message' => 'x'],
        ]]);

        $this->expectException(RepositoryUnavailable::class);

        $this->reader($response)->recentCommits($this->ref, 30);
    }

    #[Test]
    public function noErrorMessageRevealsTheUrlOrTheBodyOfTheResponse(): void
    {
        $responses = [
            new MockResponse('{"message":"token secreto abc"}', ['http_code' => 404]),
            new MockResponse('{"message":"token secreto abc"}', ['http_code' => 500]),
            new MockResponse('', ['error' => 'connection refused by api.github.com']),
        ];

        foreach ($responses as $response) {
            try {
                $this->reader($response)->branches($this->ref);
                self::fail('Debía fallar.');
            } catch (RepositoryNotFound|RepositoryUnavailable $error) {
                self::assertStringNotContainsString('secreto', $error->getMessage());
                self::assertStringNotContainsString('api.github.com', $error->getMessage());
                self::assertStringNotContainsString('acme', $error->getMessage());
            }
        }
    }

    private function reader(MockResponse $response): GitHubRepositoryReader
    {
        return new GitHubRepositoryReader(new GitHubApi(new MockHttpClient($response, 'https://api.github.com')));
    }

    /**
     * @param array<mixed> $body
     */
    private static function json(array $body): MockResponse
    {
        return new MockResponse(json_encode($body, \JSON_THROW_ON_ERROR), ['response_headers' => ['content-type: application/json']]);
    }

    private static function header(MockResponse $response, string $name): ?string
    {
        $line = $response->getRequestOptions()['normalized_headers'][$name][0] ?? null;

        return \is_string($line) ? trim(substr($line, (int) strpos($line, ':') + 1)) : null;
    }
}
