<?php

declare(strict_types=1);

namespace App\Tests\Unit\Git\Infrastructure;

use App\Git\Domain\RepositoryNotFound;
use App\Git\Domain\RepositoryRef;
use App\Git\Domain\RepositoryUnavailable;
use App\Git\Domain\SourceFile;
use App\Git\Domain\SourceFileNotFound;
use App\Git\Domain\SourceFileReader;
use App\Git\Domain\SourceFileTooLarge;
use App\Git\Infrastructure\GitHub\GitHubApi;
use App\Git\Infrastructure\GitHub\GitHubSourceFileReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GitHubSourceFileReaderTest extends TestCase
{
    private RepositoryRef $ref;

    protected function setUp(): void
    {
        $this->ref = RepositoryRef::fromUrl('https://github.com/acme/billing-api');
    }

    #[Test]
    public function listsOnlyAnalyzablePhpFilesSortedByPath(): void
    {
        $response = self::json(['tree' => [
            self::blob('src/Service/Invoice.php', 'bbb', 900),
            self::blob('src/Kernel.php', 'aaa', SourceFileReader::MAX_BYTES),
            self::blob('src/Huge.php', 'ccc', SourceFileReader::MAX_BYTES + 1),
            self::blob('vendor/acme/lib.php', 'ddd', 10),
            self::blob('node_modules/x/y.php', 'eee', 10),
            self::blob('var/cache/z.php', 'fff', 10),
            self::blob('README.md', 'ggg', 10),
            ['path' => 'src/Folder.php', 'type' => 'tree', 'sha' => 'hhh'],
        ]]);

        $files = $this->reader($response)->phpFiles($this->ref);

        self::assertSame(
            ['src/Kernel.php', 'src/Service/Invoice.php'],
            array_map(static fn (SourceFile $file): string => $file->path, $files),
        );
        self::assertSame('aaa', $files[0]->sha);
        self::assertSame(SourceFileReader::MAX_BYTES, $files[0]->size);
        self::assertSame('https://api.github.com/repos/acme/billing-api/git/trees/HEAD?recursive=1', $response->getRequestUrl());
    }

    #[Test]
    public function theListIsCappedAtFiveHundredFiles(): void
    {
        $tree = array_map(static fn (int $i): array => self::blob(\sprintf('src/F%04d.php', $i), 'sha', 1), range(1, 600));

        self::assertCount(500, $this->reader(self::json(['tree' => $tree]))->phpFiles($this->ref));
    }

    #[Test]
    public function anEmptyRepositoryHasNoFiles(): void
    {
        $response = new MockResponse('{"message":"Git Repository is empty."}', ['http_code' => 409]);

        self::assertSame([], $this->reader($response)->phpFiles($this->ref));
    }

    #[Test]
    public function listingAnUnknownRepositoryFails(): void
    {
        $this->expectException(RepositoryNotFound::class);

        $this->reader(new MockResponse('{}', ['http_code' => 404]))->phpFiles($this->ref);
    }

    #[Test]
    public function readsAFileDecodingItsContent(): void
    {
        $code = "<?php\n\necho 'Facturación';\n";
        $response = self::file('src/My Invoice.php', 'abc123', $code);

        $file = $this->reader($response)->read($this->ref, 'src/My Invoice.php');

        self::assertSame('src/My Invoice.php', $file->path);
        self::assertSame('abc123', $file->sha);
        self::assertSame($code, $file->content);
        self::assertSame('https://api.github.com/repos/acme/billing-api/contents/src/My%20Invoice.php', $response->getRequestUrl());
    }

    #[Test]
    public function readingAMissingFileFails(): void
    {
        $this->expectException(SourceFileNotFound::class);

        $this->reader(new MockResponse('{}', ['http_code' => 404]))->read($this->ref, 'src/Nope.php');
    }

    #[Test]
    public function aFileOverTheLimitIsRejected(): void
    {
        $this->expectException(SourceFileTooLarge::class);

        $this->reader(self::file('src/Huge.php', 'ccc', str_repeat('a', SourceFileReader::MAX_BYTES + 1)))
            ->read($this->ref, 'src/Huge.php');
    }

    #[Test]
    public function contentThatIsNotUtf8IsRejected(): void
    {
        $this->expectException(SourceFileNotFound::class);

        $this->reader(self::file('src/Latin1.php', 'ddd', "<?php // \xE9"))->read($this->ref, 'src/Latin1.php');
    }

    #[Test]
    #[DataProvider('forbiddenPaths')]
    public function forbiddenPathsAreRejectedWithoutCallingGitHub(string $path): void
    {
        // MockHttpClient sin respuestas falla si se hace cualquier petición.
        $reader = new GitHubSourceFileReader(new GitHubApi(new MockHttpClient([])));

        $this->expectException(SourceFileNotFound::class);

        $reader->read($this->ref, $path);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function forbiddenPaths(): iterable
    {
        yield 'sube de carpeta' => ['src/../../secreto.php'];
        yield 'absoluta' => ['/etc/passwd.php'];
        yield 'doble barra' => ['src//A.php'];
        yield 'no es PHP' => ['.env'];
        yield 'dependencias' => ['vendor/acme/lib.php'];
    }

    #[Test]
    public function theRateLimitIsReported(): void
    {
        $response = new MockResponse('{}', ['http_code' => 403, 'response_headers' => ['x-ratelimit-remaining: 0']]);

        $this->expectException(RepositoryUnavailable::class);

        $this->reader($response)->phpFiles($this->ref);
    }

    private function reader(MockResponse $response): GitHubSourceFileReader
    {
        return new GitHubSourceFileReader(new GitHubApi(new MockHttpClient($response)));
    }

    /**
     * @return array{path: string, type: string, sha: string, size: int}
     */
    private static function blob(string $path, string $sha, int $size): array
    {
        return ['path' => $path, 'type' => 'blob', 'sha' => $sha, 'size' => $size];
    }

    private static function file(string $path, string $sha, string $content): MockResponse
    {
        return self::json([
            'type' => 'file',
            'path' => $path,
            'sha' => $sha,
            'size' => \strlen($content),
            'encoding' => 'base64',
            'content' => chunk_split(base64_encode($content), 60, "\n"),
        ]);
    }

    /**
     * @param array<array-key, mixed> $body
     */
    private static function json(array $body): MockResponse
    {
        return new MockResponse(json_encode($body, \JSON_THROW_ON_ERROR), ['response_headers' => ['content-type: application/json']]);
    }
}
