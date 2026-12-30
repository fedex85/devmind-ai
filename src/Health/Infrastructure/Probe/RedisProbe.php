<?php

declare(strict_types=1);

namespace App\Health\Infrastructure\Probe;

use App\Health\Domain\DependencyProbe;
use App\Health\Domain\ProbeResult;
use Symfony\Component\Cache\Adapter\RedisAdapter;

/**
 * Abre una conexión propia con espera corta, para que un Redis caído no deje colgado el informe.
 * Sin dirección (las pruebas) no hay nada que comprobar.
 */
final readonly class RedisProbe implements DependencyProbe
{
    private const TIMEOUT_SECONDS = 2;

    public function __construct(
        #[\SensitiveParameter]
        private string $url,
    ) {
    }

    public function name(): string
    {
        return 'redis';
    }

    public function check(): ProbeResult
    {
        if ('' === $this->url) {
            return ProbeResult::up($this->name(), 'not configured');
        }

        // Al conectar, Symfony elige la base de datos (`SELECT`): si el servidor no responde, lanza una excepción.
        RedisAdapter::createConnection($this->url, [
            'timeout' => self::TIMEOUT_SECONDS,
            'read_timeout' => self::TIMEOUT_SECONDS,
        ]);

        return ProbeResult::up($this->name());
    }
}
