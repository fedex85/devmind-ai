<?php

declare(strict_types=1);

namespace App\Tests\Integration\Analysis;

use App\Analysis\Domain\AnalysisReport;
use App\Analysis\Domain\FileAnalysis;
use App\Analysis\Domain\Finding;
use App\Analysis\Domain\Severity;
use App\Analysis\Infrastructure\Persistence\Mongo\Document\FileAnalysisDocument;
use App\Analysis\Infrastructure\Persistence\Mongo\MongoFileAnalyses;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use App\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class MongoFileAnalysesTest extends IntegrationTestCase
{
    private MongoFileAnalyses $analyses;

    protected function setUp(): void
    {
        parent::setUp();

        $this->documentManager->getDocumentCollection(FileAnalysisDocument::class)->deleteMany([]);
        $this->analyses = new MongoFileAnalyses($this->documentManager);
    }

    #[Test]
    public function savesAndRecoversAReport(): void
    {
        $organizationId = OrganizationId::generate();
        $projectId = ProjectId::generate();
        $at = new \DateTimeImmutable('2026-12-23T10:00:00+00:00');
        $report = new AnalysisReport(40, 'Mal', [new Finding(null, Severity::High, 'T', 'E', 'S')]);

        $this->analyses->save(FileAnalysis::pending($organizationId, $projectId, 'src/A.php', $at));
        $this->analyses->save(FileAnalysis::pending($organizationId, $projectId, 'src/A.php', $at)->completed('sha1', 'modelo', $report, $at));
        $this->documentManager->clear();

        $found = $this->analyses->ofPath($organizationId, $projectId, 'src/A.php') ?? self::fail('No se encontró.');
        self::assertEquals($report, $found->report);
        self::assertSame('sha1', $found->sha);
        self::assertEquals($at, $found->finishedAt);
        self::assertCount(1, $this->analyses->ofProject($organizationId, $projectId));
    }

    #[Test]
    public function anotherOrganizationSeesNothing(): void
    {
        $projectId = ProjectId::generate();
        $this->analyses->save(FileAnalysis::pending(OrganizationId::generate(), $projectId, 'src/A.php', new \DateTimeImmutable()));
        $other = OrganizationId::generate();

        self::assertNull($this->analyses->ofPath($other, $projectId, 'src/A.php'));
        self::assertSame([], $this->analyses->ofProject($other, $projectId));
        self::assertSame([], $this->analyses->ofOrganization($other));
    }

    #[Test]
    public function recoversTheAnalysesOfEveryProjectOfAnOrganization(): void
    {
        $organizationId = OrganizationId::generate();
        $this->analyses->save(FileAnalysis::pending($organizationId, ProjectId::generate(), 'src/A.php', new \DateTimeImmutable()));
        $this->analyses->save(FileAnalysis::pending($organizationId, ProjectId::generate(), 'src/B.php', new \DateTimeImmutable()));

        self::assertEqualsCanonicalizing(['src/A.php', 'src/B.php'], array_column($this->analyses->ofOrganization($organizationId), 'path'));
    }
}
