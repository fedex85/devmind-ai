<?php

declare(strict_types=1);

namespace App\Tests\Unit\Support;

use App\Git\Domain\RepositorySnapshot;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use App\Tests\Support\InMemoryRepositorySnapshots;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * El fake debe comportarse como el adaptador real: si no aísla organizaciones, las pruebas unitarias mentirían.
 */
final class InMemoryRepositorySnapshotsTest extends TestCase
{
    #[Test]
    public function ofOrganizationReturnsOnlyThatOrganizationsSnapshotsAsAList(): void
    {
        $snapshots = new InMemoryRepositorySnapshots();
        $acme = OrganizationId::generate();
        $globex = OrganizationId::generate();

        $snapshots->save(RepositorySnapshot::pending($acme, ProjectId::generate()));
        $snapshots->save(RepositorySnapshot::pending($acme, ProjectId::generate()));
        $snapshots->save(RepositorySnapshot::pending($globex, ProjectId::generate()));

        $found = $snapshots->ofOrganization($acme);

        self::assertCount(2, $found);
        self::assertSame([0, 1], array_keys($found));
        foreach ($found as $snapshot) {
            self::assertTrue($snapshot->organizationId->equals($acme));
        }
        self::assertSame([], $snapshots->ofOrganization(OrganizationId::generate()));
    }
}
