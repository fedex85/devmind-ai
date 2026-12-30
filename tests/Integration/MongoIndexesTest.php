<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Analysis\Infrastructure\Persistence\Mongo\Document\FileAnalysisDocument;
use App\Git\Infrastructure\Persistence\Mongo\Document\RepositorySnapshotDocument;
use App\Incident\Infrastructure\Persistence\Mongo\Document\ErrorOccurrenceDocument;
use App\Incident\Infrastructure\Persistence\Mongo\Document\SolutionSuggestionDocument;
use App\Project\Infrastructure\Persistence\Mongo\Document\ProjectEventDocument;
use App\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Todas las consultas a MongoDB filtran por organización: cada colección necesita un índice que empiece por ella.
 */
final class MongoIndexesTest extends IntegrationTestCase
{
    /**
     * @return iterable<string, array{class-string, array<string, int>}>
     */
    public static function expectedIndexes(): iterable
    {
        yield 'fotos de repositorio' => [RepositorySnapshotDocument::class, ['organizationId' => 1, 'projectId' => 1]];
        yield 'análisis de archivos' => [FileAnalysisDocument::class, ['organizationId' => 1, 'projectId' => 1, 'path' => 1]];
        yield 'apariciones de un error' => [ErrorOccurrenceDocument::class, ['organizationId' => 1, 'projectId' => 1, 'fingerprint' => 1, 'occurredAt' => -1]];
        yield 'sugerencias' => [SolutionSuggestionDocument::class, ['organizationId' => 1, 'incidentId' => 1]];
        yield 'evento repetido' => [ErrorOccurrenceDocument::class, ['organizationId' => 1, 'projectId' => 1, 'eventId' => 1]];
        yield 'eventos de proyecto' => [ProjectEventDocument::class, ['organizationId' => 1, 'occurredAt' => -1]];
    }

    /**
     * @param class-string       $document
     * @param array<string, int> $key
     */
    #[Test]
    #[DataProvider('expectedIndexes')]
    public function theMappingDeclaresAnIndexByOrganization(string $document, array $key): void
    {
        $this->documentManager->getSchemaManager()->ensureDocumentIndexes($document);

        $keys = [];
        foreach ($this->documentManager->getDocumentCollection($document)->listIndexes() as $index) {
            $keys[] = $index->getKey();
        }

        self::assertContains($key, $keys);
    }
}
