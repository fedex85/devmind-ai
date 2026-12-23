<?php

declare(strict_types=1);

namespace App\Tests\Unit\Analysis\Domain;

use App\Analysis\Domain\AnalysisReport;
use App\Analysis\Domain\AnalysisStatus;
use App\Analysis\Domain\FileAnalysis;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FileAnalysisTest extends TestCase
{
    #[Test]
    public function aPendingAnalysisIsInProgressForFiveMinutes(): void
    {
        $at = new \DateTimeImmutable('2026-12-23T10:00:00+00:00');
        $analysis = FileAnalysis::pending(OrganizationId::generate(), ProjectId::generate(), 'src/A.php', $at);

        self::assertTrue($analysis->isInProgress($at->modify('+4 minutes')));
        self::assertFalse($analysis->isInProgress($at->modify('+5 minutes')));
    }

    #[Test]
    public function askingAgainOrFailingKeepsTheLastReport(): void
    {
        $at = new \DateTimeImmutable('2026-12-23T10:00:00+00:00');
        $organizationId = OrganizationId::generate();
        $projectId = ProjectId::generate();
        $report = new AnalysisReport(70, 'Bien', []);
        $done = FileAnalysis::pending($organizationId, $projectId, 'src/A.php', $at)->completed('sha1', 'modelo', $report, $at);

        $again = FileAnalysis::pending($organizationId, $projectId, 'src/A.php', $at, $done);
        $failed = $again->failed('No disponible.', $at);

        self::assertSame(AnalysisStatus::Pending, $again->status);
        self::assertSame(AnalysisStatus::Failed, $failed->status);
        self::assertSame($report, $failed->report);
        self::assertSame('sha1', $failed->sha);
        self::assertSame('modelo', $failed->model);
        self::assertSame('No disponible.', $failed->error);
        self::assertFalse($failed->isInProgress($at));
    }
}
