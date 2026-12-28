<?php

declare(strict_types=1);

namespace App\Tests\Unit\Analysis\Application;

use App\Analysis\Application\GetQualitySummaryHandler;
use App\Analysis\Application\GetQualitySummaryQuery;
use App\Analysis\Application\QualitySummary;
use App\Analysis\Domain\AnalysisReport;
use App\Analysis\Domain\FileAnalysis;
use App\Analysis\Domain\Finding;
use App\Analysis\Domain\Severity;
use App\Identity\Domain\UserId;
use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Project\Domain\ProjectId;
use App\Tests\Support\AccessFixture;
use App\Tests\Support\InMemoryFileAnalyses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class GetQualitySummaryHandlerTest extends TestCase
{
    private AccessFixture $fixture;
    private InMemoryFileAnalyses $analyses;
    private OrganizationId $organizationId;

    protected function setUp(): void
    {
        $this->fixture = new AccessFixture();
        $this->analyses = new InMemoryFileAnalyses();
        $this->organizationId = $this->fixture->organization();
    }

    #[Test]
    public function withoutReportsThereIsNoAverage(): void
    {
        $this->analyses->save($this->pending(ProjectId::generate(), 'src/A.php'));

        $summary = $this->summary($this->fixture->member($this->organizationId, Role::Viewer));

        self::assertFalse($summary->hasData());
        self::assertSame(0, $summary->analyzedFiles);
        self::assertNull($summary->averageScore);
    }

    #[Test]
    public function averagesTheReportsOfTheOrganizationAndCountsTheSeriousFindings(): void
    {
        $billing = ProjectId::generate();
        $worker = ProjectId::generate();
        $high = new Finding(1, Severity::High, 'T', 'E', 'S');
        $low = new Finding(2, Severity::Low, 'T', 'E', 'S');
        $this->analyses->save($this->analyzed($billing, 'src/A.php', 40, [$high, $high, $low]));
        $this->analyses->save($this->analyzed($billing, 'src/B.php', 81, []));
        // Un análisis fallido que conserva su último informe sigue contando, igual que en su página.
        $this->analyses->save($this->analyzed($worker, 'src/C.php', 90, [$high])->failed('Límite', new \DateTimeImmutable()));
        $other = FileAnalysis::pending(OrganizationId::generate(), $billing, 'src/A.php', new \DateTimeImmutable());
        $this->analyses->save($other->completed('sha', 'modelo', new AnalysisReport(0, 'Ajeno', [$high]), new \DateTimeImmutable()));

        $summary = $this->summary($this->fixture->member($this->organizationId, Role::Viewer));

        self::assertTrue($summary->hasData());
        self::assertSame(3, $summary->analyzedFiles);
        self::assertSame(70, $summary->averageScore);
        self::assertSame(3, $summary->highFindings);
        self::assertEqualsCanonicalizing([$billing->value, $worker->value], $summary->analyzedProjects);
    }

    #[Test]
    public function someoneOutsideTheOrganizationIsDenied(): void
    {
        $this->expectException(AccessDenied::class);

        $this->summary($this->fixture->user());
    }

    private function summary(UserId $actor): QualitySummary
    {
        return (new GetQualitySummaryHandler($this->fixture->access(), $this->analyses))(
            new GetQualitySummaryQuery($actor->value, $this->organizationId->value),
        );
    }

    private function pending(ProjectId $projectId, string $path): FileAnalysis
    {
        return FileAnalysis::pending($this->organizationId, $projectId, $path, new \DateTimeImmutable());
    }

    /**
     * @param list<Finding> $findings
     */
    private function analyzed(ProjectId $projectId, string $path, int $score, array $findings): FileAnalysis
    {
        return $this->pending($projectId, $path)->completed('sha', 'modelo', new AnalysisReport($score, 'Resumen', $findings), new \DateTimeImmutable());
    }
}
