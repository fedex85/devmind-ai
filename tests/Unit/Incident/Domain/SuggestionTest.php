<?php

declare(strict_types=1);

namespace App\Tests\Unit\Incident\Domain;

use App\Incident\Domain\IncidentId;
use App\Incident\Domain\SolutionSuggestion;
use App\Incident\Domain\Suggestion;
use App\Incident\Domain\SuggestionStatus;
use App\Organization\Domain\OrganizationId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SuggestionTest extends TestCase
{
    #[Test]
    public function aSuggestionNeedsACauseAndAtLeastOneStep(): void
    {
        foreach ([['', ['Paso']], ['Causa', []]] as [$cause, $steps]) {
            try {
                new Suggestion($cause, $steps);
                self::fail('Una sugerencia incompleta no sirve.');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function askingAgainOrFailingKeepsTheLastSuggestion(): void
    {
        $now = new \DateTimeImmutable('2026-12-30T10:00:00+00:00');
        $similar = [IncidentId::generate()];
        $advice = new Suggestion('Causa', ['Paso']);
        $first = SolutionSuggestion::pending(OrganizationId::generate(), IncidentId::generate(), $now);
        self::assertTrue($first->isInProgress($now->modify('+4 minutes')));
        self::assertFalse($first->isInProgress($now->modify('+5 minutes')));

        $completed = $first->completed('modelo', $advice, $similar, $now);
        self::assertSame(SuggestionStatus::Completed, $completed->status);
        self::assertFalse($completed->isInProgress($now));

        $failed = SolutionSuggestion::pending($first->organizationId, $first->incidentId, $now, $completed)->failed('Límite', $now);
        self::assertSame(SuggestionStatus::Failed, $failed->status);
        self::assertSame('Límite', $failed->error);
        self::assertSame($advice, $failed->suggestion);
        self::assertSame($similar, $failed->similarIncidents);
        self::assertSame('modelo', $failed->model);
    }
}
