<?php

declare(strict_types=1);

namespace App\Git\Application;

use App\Git\Domain\BranchKind;
use App\Git\Domain\RepositorySnapshots;
use App\Git\Domain\SyncStatus;
use App\Identity\Domain\UserId;
use App\Organization\Application\OrganizationAccess;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;
use App\Shared\Domain\Clock;

/**
 * Caso de uso (query): resumen de la actividad de los repositorios de la organización. Requiere ViewProjects.
 *
 * Una foto fallida o pendiente que conserva datos de la última sincronización correcta sigue contando
 * sus ramas y commits: son los datos que la página de detalle también muestra.
 */
final readonly class GetRepositoryActivityHandler
{
    public const DAYS = 30;

    public function __construct(
        private OrganizationAccess $access,
        private RepositorySnapshots $snapshots,
        private Clock $clock,
    ) {
    }

    public function __invoke(GetRepositoryActivityQuery $query): RepositoryActivity
    {
        $organizationId = OrganizationId::fromString($query->organizationId);
        $this->access->assertCan($organizationId, UserId::fromString($query->actorId), Permission::ViewProjects);

        $utc = new \DateTimeZone('UTC');
        $today = $this->clock->now()->setTimezone($utc)->setTime(0, 0);

        /** @var array<string, int> $countsByDay */
        $countsByDay = [];
        for ($offset = self::DAYS - 1; $offset >= 0; --$offset) {
            $countsByDay[$today->modify(\sprintf('-%d days', $offset))->format('Y-m-d')] = 0;
        }

        $branchesByKind = [];
        foreach (BranchKind::cases() as $kind) {
            $branchesByKind[$kind->value] = 0;
        }

        $synced = 0;
        $failed = 0;
        $recentCommits = 0;
        $branches = 0;
        $statusByProject = [];

        foreach ($this->snapshots->ofOrganization($organizationId) as $snapshot) {
            $statusByProject[$snapshot->projectId->value] = $snapshot->status;
            if (SyncStatus::Synced === $snapshot->status) {
                ++$synced;
            } elseif (SyncStatus::Failed === $snapshot->status) {
                ++$failed;
            }

            foreach ($snapshot->branches as $branch) {
                ++$branchesByKind[$branch->kind->value];
                ++$branches;
            }

            foreach ($snapshot->commits as $commit) {
                $day = $commit->committedAt->setTimezone($utc)->format('Y-m-d');
                if (\array_key_exists($day, $countsByDay)) {
                    ++$countsByDay[$day];
                    ++$recentCommits;
                }
            }
        }

        $commitsByDay = [];
        foreach ($countsByDay as $day => $count) {
            $commitsByDay[] = ['day' => (string) $day, 'count' => $count];
        }

        return new RepositoryActivity($synced, $failed, $recentCommits, $branches, $commitsByDay, $branchesByKind, $statusByProject);
    }
}
