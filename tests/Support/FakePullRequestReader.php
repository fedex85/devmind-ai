<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Git\Domain\PullRequest;
use App\Git\Domain\PullRequestReader;
use App\Git\Domain\RepositoryRef;

/**
 * Sustituye a GitHub, también en el contenedor de pruebas (`when@test` de services.yaml).
 */
final class FakePullRequestReader implements PullRequestReader
{
    /** @var list<PullRequest> */
    public array $pullRequests = [];

    public ?\DomainException $failure = null;

    /** @var list<string> repositorios consultados */
    public array $asked = [];

    public function put(int $number, string $title = 'Un cambio', bool $draft = false): void
    {
        $this->pullRequests[] = new PullRequest($number, $title, 'ana', 'feature/x', 'sha-'.$number, 'develop', $draft, new \DateTimeImmutable('2026-12-30T10:00:00+00:00'));
    }

    public function open(RepositoryRef $ref): array
    {
        $this->asked[] = $ref->owner.'/'.$ref->name;

        if (null !== $this->failure) {
            throw $this->failure;
        }

        return $this->pullRequests;
    }
}
