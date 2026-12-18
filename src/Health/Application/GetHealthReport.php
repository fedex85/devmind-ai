<?php

declare(strict_types=1);

namespace App\Health\Application;

use App\Health\Domain\DependencyProbe;
use App\Health\Domain\HealthReport;
use App\Health\Domain\ProbeResult;

/**
 * Caso de uso (query): construye el informe de salud agregando todas las sondas registradas.
 */
final class GetHealthReport
{
    /**
     * @param iterable<DependencyProbe> $probes
     */
    public function __construct(private readonly iterable $probes)
    {
    }

    public function __invoke(): HealthReport
    {
        $results = [];

        foreach ($this->probes as $probe) {
            try {
                $results[] = $probe->check();
            } catch (\Throwable) {
                // Una sonda rota no puede tumbar el informe, y su excepción no debe filtrarse al exterior.
                $results[] = ProbeResult::down($probe->name(), 'check failed');
            }
        }

        return new HealthReport($results);
    }
}
