<?php

declare(strict_types=1);

namespace App\Git\Application;

use App\Git\Domain\SyncStatus;

/**
 * Modelo de lectura: actividad de los repositorios de una organización para el dashboard.
 *
 * Se calcula con las fotos guardadas, que solo tienen los 30 últimos commits de cada repositorio:
 * `recentCommits` cuenta los de esas fotos que caen en la ventana, no todos los del repositorio.
 */
final readonly class RepositoryActivity
{
    /**
     * @param list<array{day: string, count: int}> $commitsByDay    los días de la ventana, del más antiguo al más reciente (UTC, Y-m-d)
     * @param array<string, int>                   $branchesByKind  por valor de BranchKind, todos presentes y en su orden
     * @param array<string, SyncStatus>            $statusByProject por id de proyecto
     */
    public function __construct(
        public int $syncedRepositories,
        public int $failedRepositories,
        public int $recentCommits,
        public int $branches,
        public array $commitsByDay,
        public array $branchesByKind,
        public array $statusByProject,
    ) {
    }

    /** Hay algo que mostrar: al menos un repositorio con ramas o commits guardados. */
    public function hasData(): bool
    {
        return $this->branches > 0 || $this->recentCommits > 0;
    }

    /** El máximo diario, para escalar el gráfico (nunca 0, para no dividir por cero). */
    public function busiestDay(): int
    {
        return max(1, ...array_column($this->commitsByDay, 'count'));
    }
}
