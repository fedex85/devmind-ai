<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Git\Domain\Branch;
use App\Git\Domain\BranchKind;
use App\Git\Domain\CommitSummary;
use App\Git\Domain\RepositorySnapshot;
use App\Git\Domain\SyncStatus;
use App\Git\Domain\Tag;
use App\Git\Infrastructure\Persistence\Mongo\Document\RepositorySnapshotDocument;
use App\Git\Infrastructure\Persistence\Mongo\MongoRepositorySnapshots;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Project\Domain\ProjectId;
use App\Tests\Support\WebIntegrationTestCase;
use Doctrine\DBAL\Connection;
use Doctrine\ODM\MongoDB\DocumentManager;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class ProjectDetailTest extends WebIntegrationTestCase
{
    private const REPOSITORY = 'https://github.com/acme/billing-api.git';
    private const GITLAB = 'https://gitlab.com/acme/billing-api.git';

    protected function setUp(): void
    {
        parent::setUp();

        $this->documentManager()->getDocumentCollection(RepositorySnapshotDocument::class)->deleteMany([]);
    }

    #[Test]
    public function anonymousVisitorsAreSentToTheLogin(): void
    {
        $this->client->request('GET', $this->detailUrl(OrganizationId::generate(), ProjectId::generate()));

        self::assertResponseRedirects();
        self::assertStringEndsWith('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    #[Test]
    public function aMemberSeesTheSnapshotWithBranchesByKindTagsAndCommits(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Viewer);
        $admin = $this->registerUser('admin@example.com');
        $this->addMember($acme, $admin, Role::Admin);
        $this->logIn('admin@example.com');
        $projectId = $this->registerProject($acme, 'billing-api');
        $this->seed(RepositorySnapshot::synced(
            $acme,
            $projectId,
            [
                new Branch('main', BranchKind::Main, 'a1b2c3d4e5'),
                new Branch('develop', BranchKind::Develop, 'b2c3d4e5f6'),
                new Branch('feature/login', BranchKind::Feature, 'c3d4e5f6a7'),
                new Branch('feature/pagos', BranchKind::Feature, 'd4e5f6a7b8'),
            ],
            [new Tag('v1.0.0', 'a1b2c3d4e5')],
            [new CommitSummary('a1b2c3d4e5f6a7b8', 'Ana', 'Añade el login', new \DateTimeImmutable('2026-12-17T10:30:00+00:00'))],
            new \DateTimeImmutable('2026-12-18T12:00:00+00:00'),
        ));
        $this->switchUser('ana@example.com');

        $crawler = $this->client->request('GET', $this->detailUrl($acme, $projectId));

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('billing-api', $crawler->filter('h1')->text());
        self::assertStringContainsString(self::REPOSITORY, $crawler->filter('main')->text());
        self::assertCount(1, $crawler->filter('[data-sync-status="synced"]'));
        self::assertCount(1, $crawler->filter('[data-branch-kind="main"]'));
        self::assertCount(1, $crawler->filter('[data-branch-kind="develop"]'));
        self::assertCount(2, $crawler->filter('[data-branch-kind="feature"]'));
        self::assertCount(0, $crawler->filter('[data-branch-kind="release"]'));
        self::assertSame(['feature/login', 'feature/pagos'], $this->firstWords($crawler->filter('[data-branch-kind="feature"]')));
        self::assertCount(1, $crawler->filter('[data-tag]'));
        self::assertStringContainsString('v1.0.0', $crawler->filter('[data-tag]')->text());

        $commit = $crawler->filter('[data-commit]');
        self::assertCount(1, $commit);
        self::assertStringContainsString('a1b2c3d', $commit->text());
        self::assertStringNotContainsString('a1b2c3d4e5f6a7b8', $commit->text());
        self::assertStringContainsString('Ana', $commit->text());
        self::assertStringContainsString('Añade el login', $commit->text());
        // Las fechas se guardan en UTC y se muestran en la hora de Madrid (UTC+1 en diciembre).
        self::assertStringContainsString('2026-12-17 11:30', $commit->text());
        self::assertStringContainsString('2026-12-18 13:00', $crawler->filter('section[aria-label="Sincronización"] time')->text());
    }

    #[Test]
    public function aProjectNeverSyncedShowsTheEmptyStateWithTheButton(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Developer);
        $this->logIn('ana@example.com');
        $projectId = $this->registerProject($acme, 'billing-api');

        $crawler = $this->client->request('GET', $this->detailUrl($acme, $projectId));

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('[data-empty-state]'));
        self::assertCount(1, $crawler->filter('[data-sync-status="none"]'));
        self::assertCount(0, $crawler->filter('[data-commit]'));
        self::assertCount(1, $crawler->filter('form[action="'.$this->syncUrl($acme, $projectId).'"]'));
    }

    #[Test]
    public function theSyncButtonIsOnlyShownToRolesThatCanSync(): void
    {
        $acme = $this->createOrganization('acme');
        foreach ([Role::Admin, Role::Developer, Role::Viewer] as $role) {
            $this->addMember($acme, $this->registerUser($role->value.'@example.com'), $role);
        }
        $this->logIn('admin@example.com');
        $projectId = $this->registerProject($acme, 'billing-api');

        foreach ([Role::Admin->value => 1, Role::Developer->value => 1, Role::Viewer->value => 0] as $roleName => $forms) {
            $this->switchUser($roleName.'@example.com');
            $crawler = $this->client->request('GET', $this->detailUrl($acme, $projectId));

            self::assertResponseIsSuccessful();
            self::assertCount($forms, $crawler->filter('form[action="'.$this->syncUrl($acme, $projectId).'"]'), $roleName);
        }
    }

    #[Test]
    public function aDeveloperRequestsTheSyncAndTheSnapshotIsPendingWithOneQueuedMessage(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Developer);
        $this->logIn('ana@example.com');
        $projectId = $this->registerProject($acme, 'billing-api');
        $token = $this->csrfToken($this->detailUrl($acme, $projectId), $this->syncUrl($acme, $projectId));

        $this->client->request('POST', $this->syncUrl($acme, $projectId), ['_csrf_token' => $token]);

        self::assertResponseStatusCodeSame(303);
        self::assertStringEndsWith($this->detailUrl($acme, $projectId), (string) $this->client->getResponse()->headers->get('Location'));
        self::assertSame(SyncStatus::Pending, $this->snapshot($acme, $projectId)?->status);
        self::assertCount(1, $this->queued());

        $crawler = $this->client->request('GET', $this->detailUrl($acme, $projectId));
        self::assertCount(1, $crawler->filter('[data-sync-status="pending"]'));
        self::assertCount(1, $crawler->filter('form button[disabled]'));
    }

    #[Test]
    public function aStuckSyncCanBeLaunchedAgain(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');
        $projectId = $this->registerProject($acme, 'billing-api');
        $this->seed(RepositorySnapshot::pending($acme, $projectId, new \DateTimeImmutable('-1 hour')));

        $crawler = $this->client->request('GET', $this->detailUrl($acme, $projectId));

        self::assertCount(1, $crawler->filter('[data-pending-stale]'));
        self::assertCount(0, $crawler->filter('form button[disabled]'));
    }

    #[Test]
    public function aViewerThatForcesThePostGets403AndNothingIsQueued(): void
    {
        $luis = $this->registerUser('luis@example.com');
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $other = $this->createOrganization('otra');
        $this->addMember($acme, $luis, Role::Admin);
        $this->addMember($other, $luis, Role::Admin);
        $this->addMember($acme, $ana, Role::Viewer);
        $this->addMember($other, $ana, Role::Developer);
        $this->logIn('luis@example.com');
        $projectInAcme = $this->registerProject($acme, 'billing-api');
        $projectInOther = $this->registerProject($other, 'otro-proyecto');
        $this->switchUser('ana@example.com');
        // En `acme` no se le muestra el botón, pero el token CSRF es de sesión: lo toma de otra organización
        // donde sí puede sincronizar. Así el 403 que se comprueba es el de autorización, no el del CSRF.
        $token = $this->csrfToken($this->detailUrl($other, $projectInOther), $this->syncUrl($other, $projectInOther));

        $this->client->request('POST', $this->syncUrl($acme, $projectInAcme), ['_csrf_token' => $token]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->queued());
        self::assertNull($this->snapshot($acme, $projectInAcme));
    }

    #[Test]
    public function aPostWithoutAValidCsrfTokenQueuesNothing(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');
        $projectId = $this->registerProject($acme, 'billing-api');
        $this->client->request('GET', $this->detailUrl($acme, $projectId));

        $this->client->request('POST', $this->syncUrl($acme, $projectId));
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', $this->syncUrl($acme, $projectId), ['_csrf_token' => 'inventado']);
        self::assertResponseStatusCodeSame(403);

        self::assertSame([], $this->queued());
        self::assertNull($this->snapshot($acme, $projectId));
    }

    #[Test]
    public function aProjectWhoseUrlIsNotGitHubShowsAnInlineErrorAndQueuesNothing(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');
        $projectId = $this->registerProject($acme, 'billing-api');
        $this->turnIntoLegacy($projectId, self::GITLAB);
        $token = $this->csrfToken($this->detailUrl($acme, $projectId), $this->syncUrl($acme, $projectId));

        $crawler = $this->client->request('POST', $this->syncUrl($acme, $projectId), ['_csrf_token' => $token]);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $crawler->filter('[data-form-error]'));
        self::assertStringContainsString('GitHub', $crawler->filter('[data-form-error]')->text());
        self::assertSame([], $this->queued());
        self::assertNull($this->snapshot($acme, $projectId));
    }

    #[Test]
    public function aProjectOfAnotherOrganizationOrOneThatDoesNotExistIsNotFound(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $luis = $this->registerUser('luis@example.com');
        $acme = $this->createOrganization('acme');
        $globex = $this->createOrganization('globex');
        $this->addMember($acme, $ana, Role::Admin);
        $this->addMember($globex, $luis, Role::Admin);
        $this->logIn('luis@example.com');
        $projectOfGlobex = $this->registerProject($globex, 'secreto-de-globex');
        $this->switchUser('ana@example.com');
        $ownProject = $this->registerProject($acme, 'propio');
        $token = $this->csrfToken($this->detailUrl($acme, $ownProject), $this->syncUrl($acme, $ownProject));

        $this->client->request('GET', $this->detailUrl($acme, $projectOfGlobex));
        self::assertResponseStatusCodeSame(404);
        self::assertStringNotContainsString('secreto-de-globex', (string) $this->client->getResponse()->getContent());

        $this->client->request('POST', $this->syncUrl($acme, $projectOfGlobex), ['_csrf_token' => $token]);
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', $this->detailUrl($acme, ProjectId::generate()));
        self::assertResponseStatusCodeSame(404);

        self::assertSame([], $this->queued());
        self::assertNull($this->snapshot($globex, $projectOfGlobex));
    }

    #[Test]
    public function aForeignAndANonexistentOrganizationProduceTheSame403(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $luis = $this->registerUser('luis@example.com');
        $acme = $this->createOrganization('acme');
        $secret = $this->createOrganization('secreto');
        $this->addMember($acme, $ana, Role::Admin);
        $this->addMember($secret, $luis, Role::Admin);
        $this->logIn('luis@example.com');
        $secretProject = $this->registerProject($secret, 'billing-api');
        $this->switchUser('ana@example.com');
        $ownProject = $this->registerProject($acme, 'propio');
        $token = $this->csrfToken($this->detailUrl($acme, $ownProject), $this->syncUrl($acme, $ownProject));

        $this->client->request('GET', $this->detailUrl($secret, $secretProject));
        self::assertResponseStatusCodeSame(403);
        $foreignGet = (string) $this->client->getResponse()->getContent();
        $this->client->request('GET', $this->detailUrl(OrganizationId::generate(), $secretProject));
        self::assertResponseStatusCodeSame(403);
        self::assertSame($foreignGet, (string) $this->client->getResponse()->getContent());

        $this->client->request('POST', $this->syncUrl($secret, $secretProject), ['_csrf_token' => $token]);
        self::assertResponseStatusCodeSame(403);
        $foreignPost = (string) $this->client->getResponse()->getContent();
        $this->client->request('POST', $this->syncUrl(OrganizationId::generate(), $secretProject), ['_csrf_token' => $token]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame($foreignPost, (string) $this->client->getResponse()->getContent());

        self::assertSame([], $this->queued());
    }

    #[Test]
    public function textComingFromGitHubIsEscaped(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');
        $projectId = $this->registerProject($acme, 'billing-api');
        $this->seed(RepositorySnapshot::synced(
            $acme,
            $projectId,
            [new Branch('<script>alert(1)</script>', BranchKind::Other, 'a1b2c3d4e5')],
            [new Tag('<b>v1</b>', 'a1b2c3d4e5')],
            [new CommitSummary('a1b2c3d4e5f6', '<i>Mallory</i>', '<img src=x onerror=alert(1)>', new \DateTimeImmutable('2026-12-17T10:30:00+00:00'))],
            new \DateTimeImmutable('2026-12-18T12:00:00+00:00'),
        ));

        $this->client->request('GET', $this->detailUrl($acme, $projectId));

        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringNotContainsString('<img src=x onerror=alert(1)>', $html);
        self::assertStringNotContainsString('<b>v1</b>', $html);
        self::assertStringNotContainsString('<i>Mallory</i>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
    }

    #[Test]
    public function aFailedSnapshotShowsTheUserMessageAndNothingInternal(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');
        $projectId = $this->registerProject($acme, 'billing-api');
        $this->seed(RepositorySnapshot::failed($acme, $projectId, 'GitHub no está disponible ahora mismo. Inténtalo más tarde.', new \DateTimeImmutable('2026-12-19T09:00:00+00:00')));

        $crawler = $this->client->request('GET', $this->detailUrl($acme, $projectId));

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('[data-sync-status="failed"]'));
        self::assertStringContainsString('GitHub no está disponible ahora mismo.', $crawler->filter('[data-sync-error]')->text());
        // Mismo color de aviso que en el dashboard.
        self::assertStringContainsString('text-warn', (string) $crawler->filter('[data-sync-status="failed"]')->attr('class'));
        self::assertStringContainsString('text-warn', (string) $crawler->filter('[data-sync-alert]')->attr('class'));
        $html = (string) $this->client->getResponse()->getContent();
        foreach (['Exception', 'api.github.com', 'Stack trace', '.php'] as $internal) {
            self::assertStringNotContainsString($internal, $html, $internal);
        }
    }

    #[Test]
    public function aFailedSnapshotKeepsShowingTheLastGoodData(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');
        $projectId = $this->registerProject($acme, 'billing-api');
        $previous = RepositorySnapshot::synced(
            $acme,
            $projectId,
            [new Branch('main', BranchKind::Main, 'a1b2c3d4e5')],
            [],
            [],
            new \DateTimeImmutable('2026-12-18T12:00:00+00:00'),
        );
        $this->seed(RepositorySnapshot::failed($acme, $projectId, 'GitHub no está disponible ahora mismo. Inténtalo más tarde.', new \DateTimeImmutable('2026-12-19T09:00:00+00:00'))->withPreviousData($previous));

        $crawler = $this->client->request('GET', $this->detailUrl($acme, $projectId));

        self::assertCount(1, $crawler->filter('[data-sync-status="failed"]'));
        self::assertCount(1, $crawler->filter('[data-branch-kind="main"]'));
        self::assertCount(1, $crawler->filter('[data-stale-note]'));
    }

    #[Test]
    public function theProjectListLinksEachProjectToItsDetail(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');
        $projectId = $this->registerProject($acme, 'billing-api');

        $crawler = $this->client->request('GET', '/app/organizations/'.$acme->value.'/projects');

        self::assertSame($this->detailUrl($acme, $projectId), $crawler->filter('[data-project] a')->attr('href'));
    }

    /** Cierra la sesión actual y entra con otro usuario: `/login` redirige si ya hay sesión. */
    private function switchUser(string $email): void
    {
        $this->client->request('GET', '/logout');
        $this->logIn($email);
    }

    private function registerProject(OrganizationId $organizationId, string $name): ProjectId
    {
        $this->apiRequest('POST', '/organizations/'.$organizationId->value.'/projects', ['name' => $name, 'repositoryUrl' => self::REPOSITORY]);
        self::assertResponseStatusCodeSame(201);

        return ProjectId::fromString((string) $this->jsonResponse()['id']);
    }

    /** Simula un proyecto registrado antes de exigir GitHub: ya no se puede crear por la API. */
    private function turnIntoLegacy(ProjectId $projectId, string $url): void
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement('UPDATE projects SET repository_url = ? WHERE id = ?', [$url, $projectId->value]);
    }

    /**
     * @return non-empty-string
     */
    private function detailUrl(OrganizationId $organizationId, ProjectId $projectId): string
    {
        return '/app/organizations/'.$organizationId->value.'/projects/'.$projectId->value;
    }

    /**
     * @return non-empty-string
     */
    private function syncUrl(OrganizationId $organizationId, ProjectId $projectId): string
    {
        return $this->detailUrl($organizationId, $projectId).'/sync';
    }

    private function documentManager(): DocumentManager
    {
        $odm = self::getContainer()->get('doctrine_mongodb');
        if (!$odm instanceof ManagerRegistry) {
            throw new \LogicException('El registro de Doctrine ODM no está disponible en el contenedor de pruebas.');
        }

        $documentManager = $odm->getManager();
        if (!$documentManager instanceof DocumentManager) {
            throw new \LogicException('No se pudo obtener el DocumentManager por defecto.');
        }

        return $documentManager;
    }

    private function seed(RepositorySnapshot $snapshot): void
    {
        (new MongoRepositorySnapshots($this->documentManager()))->save($snapshot);
    }

    private function snapshot(OrganizationId $organizationId, ProjectId $projectId): ?RepositorySnapshot
    {
        $documentManager = $this->documentManager();
        $documentManager->clear();

        return (new MongoRepositorySnapshots($documentManager))->ofProject($organizationId, $projectId);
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

    /**
     * Primera palabra del texto de cada nodo (el nombre de la rama, antes del sha).
     *
     * @return list<string>
     */
    private function firstWords(Crawler $nodes): array
    {
        return $nodes->each(static fn (Crawler $node): string => explode(' ', trim($node->text()))[0]);
    }
}
