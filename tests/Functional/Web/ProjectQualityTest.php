<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Analysis\Domain\AnalysisReport;
use App\Analysis\Domain\AnalysisStatus;
use App\Analysis\Domain\FileAnalysis;
use App\Analysis\Domain\Finding;
use App\Analysis\Domain\Severity;
use App\Analysis\Infrastructure\Messaging\AnalyzeFileMessage;
use App\Analysis\Infrastructure\Persistence\Mongo\Document\FileAnalysisDocument;
use App\Analysis\Infrastructure\Persistence\Mongo\MongoFileAnalyses;
use App\Git\Domain\RepositoryUnavailable;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Project\Domain\ProjectId;
use App\Tests\Support\FakeSourceFileReader;
use App\Tests\Support\WebIntegrationTestCase;
use Doctrine\DBAL\Connection;
use Doctrine\ODM\MongoDB\DocumentManager;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class ProjectQualityTest extends WebIntegrationTestCase
{
    private OrganizationId $acme;
    private ProjectId $projectId;
    private FakeSourceFileReader $reader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->documentManager()->getDocumentCollection(FileAnalysisDocument::class)->deleteMany([]);

        $reader = self::getContainer()->get(FakeSourceFileReader::class);
        self::assertInstanceOf(FakeSourceFileReader::class, $reader);
        $this->reader = $reader;
        $this->reader->put('src/A.php', 'sha-a');
        $this->reader->put('src/B.php', 'sha-b');

        $this->acme = $this->createOrganization('acme');
        foreach ([Role::Admin, Role::Developer, Role::Viewer] as $role) {
            $this->addMember($this->acme, $this->registerUser($role->value.'@example.com'), $role);
        }
        $this->logIn('admin@example.com');
        $this->projectId = $this->registerProject($this->acme, 'billing-api');
    }

    #[Test]
    public function theProjectLinksToItsQualityPage(): void
    {
        $crawler = $this->client->request('GET', $this->projectUrl());

        self::assertCount(1, $crawler->filter('a[href="'.$this->qualityUrl().'"]'));
    }

    #[Test]
    public function listsTheFilesAndOnlyRolesThatCanAnalyzeSeeTheButtons(): void
    {
        $this->seed($this->completed('src/A.php', 'sha-viejo'));

        foreach ([Role::Admin->value => 2, Role::Developer->value => 2, Role::Viewer->value => 0] as $role => $buttons) {
            $this->switchUser($role.'@example.com');
            $crawler = $this->client->request('GET', $this->qualityUrl());

            self::assertResponseIsSuccessful();
            self::assertCount(2, $crawler->filter('[data-file]'), $role);
            self::assertCount(1, $crawler->filter('[data-file="src/A.php"] [data-score]'), $role);
            self::assertCount(1, $crawler->filter('[data-file="src/A.php"] [data-outdated]'), $role);
            self::assertCount(1, $crawler->filter('[data-file="src/B.php"] [data-analysis-status="none"]'), $role);
            self::assertCount($buttons, $crawler->filter('button[name="path"]'), $role);
        }
    }

    #[Test]
    public function aDeveloperAsksForAnAnalysisAndLandsOnItsReport(): void
    {
        $this->switchUser('developer@example.com');
        $token = $this->csrfToken($this->qualityUrl(), $this->analyzeUrl());

        $this->client->request('POST', $this->analyzeUrl(), ['_csrf_token' => $token, 'path' => 'src/A.php']);

        self::assertResponseStatusCodeSame(303);
        $reportUrl = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith($this->qualityUrl().'/report?path=', $reportUrl);
        self::assertCount(1, $this->queued());
        $message = $this->queued()[0]->getMessage();
        self::assertInstanceOf(AnalyzeFileMessage::class, $message);
        self::assertSame('src/A.php', $message->path);

        // Recargar el informe mientras se espera no gasta cuota de GitHub.
        $listings = $this->reader->listings;
        $crawler = $this->client->request('GET', $reportUrl);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('[data-analysis-status="pending"]'));
        self::assertCount(1, $crawler->filter('form button[disabled]'));
        self::assertSame($listings, $this->reader->listings);
    }

    #[Test]
    public function aViewerThatForcesThePostGets403AndNothingIsQueued(): void
    {
        $token = $this->csrfTokenOfAViewerFromAnotherOrganization();

        $this->client->request('POST', $this->analyzeUrl(), ['_csrf_token' => $token, 'path' => 'src/A.php']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->queued());
        self::assertNull($this->analysis('src/A.php'));
    }

    #[Test]
    public function aPostWithoutAValidCsrfTokenQueuesNothing(): void
    {
        $this->client->request('POST', $this->analyzeUrl(), ['_csrf_token' => 'inventado', 'path' => 'src/A.php']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->queued());
    }

    #[Test]
    public function aPathThatCannotBeAnalyzedIsNotFound(): void
    {
        $token = $this->csrfToken($this->qualityUrl(), $this->analyzeUrl());

        $this->client->request('POST', $this->analyzeUrl(), ['_csrf_token' => $token, 'path' => '../.env']);

        self::assertResponseStatusCodeSame(404);
        self::assertSame([], $this->queued());
    }

    #[Test]
    public function theReportShowsTheScoreAndTheFindingsEscaped(): void
    {
        $this->seed($this->completed('src/A.php', 'sha-a', new AnalysisReport(35, 'Resumen <b>malo</b>', [
            new Finding(4, Severity::High, 'Inyección SQL', '<script>alert(1)</script>', 'Usa parámetros.'),
            new Finding(null, Severity::Low, 'Nombre poco claro', 'Cuesta leerlo.', 'Renómbralo.'),
        ])));
        $this->switchUser('viewer@example.com');

        $crawler = $this->client->request('GET', $this->reportUrl('src/A.php'));

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('35', $crawler->filter('[data-score]')->text());
        self::assertCount(2, $crawler->filter('[data-finding]'));
        $high = $crawler->filter('[data-finding="high"]')->text();
        self::assertStringContainsString('Inyección SQL', $high);
        self::assertStringContainsString('Línea 4', $high);
        self::assertStringContainsString('Usa parámetros.', $high);
        self::assertStringNotContainsString('Línea', $crawler->filter('[data-finding="low"]')->text());
        self::assertCount(0, $crawler->filter('form[action="'.$this->analyzeUrl().'"]'));
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringNotContainsString('<b>malo</b>', $html);
    }

    #[Test]
    public function aFailedAnalysisShowsItsMessageAndKeepsTheLastReport(): void
    {
        $failed = FileAnalysis::pending($this->acme, $this->projectId, 'src/A.php', new \DateTimeImmutable(), $this->completed('src/A.php', 'sha-a'))
            ->failed('Se alcanzó el límite del servicio de análisis.', new \DateTimeImmutable());
        $this->seed($failed);

        $crawler = $this->client->request('GET', $this->reportUrl('src/A.php'));

        self::assertStringContainsString('Se alcanzó el límite', $crawler->filter('[data-analysis-error]')->text());
        self::assertCount(1, $crawler->filter('[data-score]'));
        self::assertCount(0, $crawler->filter('form button[disabled]'));
    }

    #[Test]
    public function ifGitHubFailsThePageExplainsItAndKeepsTheReports(): void
    {
        $this->seed($this->completed('src/A.php', 'sha-a'));
        $this->reader->failure = RepositoryUnavailable::rateLimited();

        $crawler = $this->client->request('GET', $this->qualityUrl());

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('límite de peticiones a GitHub', $crawler->filter('[data-files-error]')->text());
        self::assertCount(1, $crawler->filter('[data-file]'));
    }

    #[Test]
    public function aRepositoryThatIsNotOnGitHubIsA422(): void
    {
        $token = $this->csrfToken($this->qualityUrl(), $this->analyzeUrl());
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement('UPDATE projects SET repository_url = ? WHERE id = ?', ['https://gitlab.com/acme/billing-api', $this->projectId->value]);
        $this->entityManager->clear();

        $crawler = $this->client->request('POST', $this->analyzeUrl(), ['_csrf_token' => $token, 'path' => 'src/A.php']);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('GitHub', $crawler->filter('[data-files-error]')->text());
        self::assertSame([], $this->queued());
    }

    #[Test]
    public function aForeignOrganizationIs403AndAProjectOrReportThatDoesNotExistIs404(): void
    {
        $this->client->request('GET', $this->qualityUrl(OrganizationId::generate()));
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', $this->qualityUrl(null, ProjectId::generate()));
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', $this->reportUrl('src/B.php'));
        self::assertResponseStatusCodeSame(404);
    }

    /** El token CSRF es de sesión: el lector lo toma de otra organización donde sí ve el formulario. */
    private function csrfTokenOfAViewerFromAnotherOrganization(): string
    {
        $other = $this->createOrganization('otra');
        $viewer = $this->registerUser('luis@example.com');
        $this->addMember($other, $viewer, Role::Developer);
        $this->addMember($this->acme, $viewer, Role::Viewer);
        $this->switchUser('luis@example.com');
        $project = $this->registerProject($other, 'otro-proyecto');

        return $this->csrfToken($this->qualityUrl($other, $project), $this->qualityUrl($other, $project).'/analyze');
    }

    private function switchUser(string $email): void
    {
        $this->client->request('GET', '/logout');
        $this->logIn($email);
    }

    private function registerProject(OrganizationId $organizationId, string $name): ProjectId
    {
        $this->apiRequest('POST', '/organizations/'.$organizationId->value.'/projects', ['name' => $name, 'repositoryUrl' => 'https://github.com/acme/billing-api']);
        self::assertResponseStatusCodeSame(201);

        return ProjectId::fromString((string) $this->jsonResponse()['id']);
    }

    /**
     * @return non-empty-string
     */
    private function projectUrl(?OrganizationId $organizationId = null, ?ProjectId $projectId = null): string
    {
        return '/app/organizations/'.($organizationId ?? $this->acme)->value.'/projects/'.($projectId ?? $this->projectId)->value;
    }

    /**
     * @return non-empty-string
     */
    private function qualityUrl(?OrganizationId $organizationId = null, ?ProjectId $projectId = null): string
    {
        return $this->projectUrl($organizationId, $projectId).'/quality';
    }

    /**
     * @return non-empty-string
     */
    private function analyzeUrl(): string
    {
        return $this->qualityUrl().'/analyze';
    }

    /**
     * @return non-empty-string
     */
    private function reportUrl(string $path): string
    {
        return $this->qualityUrl().'/report?path='.rawurlencode($path);
    }

    private function completed(string $path, string $sha, ?AnalysisReport $report = null): FileAnalysis
    {
        return FileAnalysis::pending($this->acme, $this->projectId, $path, new \DateTimeImmutable())
            ->completed($sha, 'modelo-de-prueba', $report ?? new AnalysisReport(80, 'Bien.', []), new \DateTimeImmutable());
    }

    private function seed(FileAnalysis $analysis): void
    {
        (new MongoFileAnalyses($this->documentManager()))->save($analysis);
    }

    private function analysis(string $path): ?AnalysisStatus
    {
        $documentManager = $this->documentManager();
        $documentManager->clear();

        return (new MongoFileAnalyses($documentManager))->ofPath($this->acme, $this->projectId, $path)?->status;
    }

    private function documentManager(): DocumentManager
    {
        $odm = self::getContainer()->get('doctrine_mongodb');
        self::assertInstanceOf(ManagerRegistry::class, $odm);
        $documentManager = $odm->getManager();
        self::assertInstanceOf(DocumentManager::class, $documentManager);

        return $documentManager;
    }

    /**
     * @return list<Envelope>
     */
    private function queued(): array
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return array_values($transport->getSent());
    }
}
