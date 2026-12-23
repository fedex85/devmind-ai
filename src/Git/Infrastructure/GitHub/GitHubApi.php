<?php

declare(strict_types=1);

namespace App\Git\Infrastructure\GitHub;

use App\Git\Domain\RepositoryNotFound;
use App\Git\Domain\RepositoryRef;
use App\Git\Domain\RepositoryUnavailable;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Peticiones GET a la API REST de GitHub, sin autenticar, y traducción de sus errores al dominio.
 */
final readonly class GitHubApi
{
    private const API = 'https://api.github.com';

    public function __construct(private HttpClientInterface $http)
    {
    }

    /**
     * @param string                    $resource        ruta dentro del repositorio, ya codificada
     * @param array<string, int|string> $query
     * @param bool                      $emptyOnConflict GitHub responde 409 al consultar un repositorio vacío
     *
     * @return array<array-key, mixed>
     */
    public function get(RepositoryRef $ref, string $resource, array $query = [], bool $emptyOnConflict = false): array
    {
        $url = \sprintf('%s/repos/%s/%s/%s', self::API, rawurlencode($ref->owner), rawurlencode($ref->name), $resource);

        try {
            $response = $this->http->request('GET', $url, [
                'query' => $query,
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

            if (409 === $status && $emptyOnConflict) {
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

            return $response->toArray(false);
        } catch (ExceptionInterface) {
            // Transporte caído o cuerpo ilegible (ambos son ExceptionInterface): no se propaga nada del fallo original.
            throw RepositoryUnavailable::create();
        }
    }
}
