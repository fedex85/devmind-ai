<?php

declare(strict_types=1);

namespace App\Tests\Integration\Incident;

use App\Incident\Domain\IncidentId;
use App\Incident\Domain\SolutionSuggestion;
use App\Incident\Domain\Suggestion;
use App\Incident\Domain\SuggestionStatus;
use App\Incident\Infrastructure\Persistence\Mongo\MongoSolutionSuggestions;
use App\Organization\Domain\OrganizationId;
use App\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class MongoSolutionSuggestionsTest extends IntegrationTestCase
{
    #[Test]
    public function savesAndRecoversASuggestionOnlyInsideItsOrganization(): void
    {
        $suggestions = new MongoSolutionSuggestions($this->documentManager);
        $organizationId = OrganizationId::generate();
        $incidentId = IncidentId::generate();
        $similar = [IncidentId::generate(), IncidentId::generate()];
        $at = new \DateTimeImmutable('2026-12-30T10:00:00+00:00');
        $pending = SolutionSuggestion::pending($organizationId, $incidentId, $at);

        $suggestions->save($pending);
        $this->documentManager->clear();
        self::assertEquals($pending, $suggestions->ofIncident($organizationId, $incidentId));

        $completed = $pending->completed('modelo', new Suggestion('Causa', ['Uno', 'Dos']), $similar, $at);
        $suggestions->save($completed);
        $this->documentManager->clear();

        $found = $suggestions->ofIncident($organizationId, $incidentId) ?? self::fail('No se encontró.');
        self::assertSame(SuggestionStatus::Completed, $found->status);
        self::assertEquals($completed, $found);
        self::assertNull($suggestions->ofIncident(OrganizationId::generate(), $incidentId));
    }
}
