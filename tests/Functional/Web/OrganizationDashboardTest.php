<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Analysis\Domain\AnalysisReport;
use App\Analysis\Domain\FileAnalysis;
use App\Analysis\Domain\Finding;
use App\Analysis\Domain\Severity;
use App\Analysis\Infrastructure\Persistence\Mongo\MongoFileAnalyses;
use App\Git\Domain\Branch;
use App\Git\Domain\BranchKind;
use App\Git\Domain\CommitSummary;
use App\Git\Domain\RepositorySnapshot;
use App\Git\Infrastructure\Persistence\Mongo\Document\RepositorySnapshotDocument;
use App\Git\Infrastructure\Persistence\Mongo\MongoRepositorySnapshots;
use App\Incident\Domain\Fingerprint;
use App\Incident\Domain\Incident;
use App\Incident\Domain\IncidentId;
use App\Incident\Infrastructure\Persistence\Doctrine\DoctrineIncidentRepository;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Project\Domain\ProjectEvent;
use App\Project\Domain\ProjectId;
use App\Project\Infrastructure\Persistence\Mongo\MongoProjectEventLog;
use App\Tests\Support\ErrorReports;
use App\Tests\Support\WebIntegrationTestCase;
use Doctrine\ODM\MongoDB\DocumentManager;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\Test;

final class OrganizationDashboardTest extends WebIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->documentManager()->getDocumentCollection(RepositorySnapshotDocument::class)->deleteMany([]);
    }

    #[Test]
    public function anonymousVisitorsAreSentToTheLogin(): void
    {
        $this->client->request('GET', '/app/organizations/'.OrganizationId::generate()->value);

        self::assertResponseRedirects();
        self::assertStringEndsWith('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    #[Test]
    public function aMemberSeesTheFiguresTheRoleAndTheRecentActivity(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $luis = $this->registerUser('luis@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->addMember($acme, $luis, Role::Viewer);
        $this->logIn('ana@example.com');
        $this->apiRequest('POST', '/organizations/'.$acme->value.'/projects', ['name' => 'billing-api', 'repositoryUrl' => 'https://github.com/acme/billing-api.git']);
        self::assertResponseStatusCodeSame(201);

        $crawler = $this->client->request('GET', '/app/organizations/'.$acme->value);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Acme', $crawler->filter('h1')->text());
        self::assertSame('admin', trim($crawler->filter('[data-role]')->text()));
        self::assertSame('/app/organizations/'.$acme->value.'/projects', $crawler->filter('a[data-link="projects"]')->attr('href'));
        self::assertSame('/app/organizations/'.$acme->value.'/members', $crawler->filter('a[data-link="members"]')->attr('href'));
        self::assertSame('1', trim($crawler->filter('[data-metric="projects"] [data-value]')->text()));
        self::assertSame('1', trim($crawler->filter('[data-metric="members-admin"] [data-value]')->text()));
        self::assertSame('0', trim($crawler->filter('[data-metric="members-developer"] [data-value]')->text()));
        self::assertSame('1', trim($crawler->filter('[data-metric="members-viewer"] [data-value]')->text()));
        $activity = $crawler->filter('[data-activity]');
        self::assertCount(1, $activity);
        self::assertStringContainsString('billing-api', $activity->text());
        self::assertStringContainsString('Proyecto registrado', $activity->text());
        self::assertSame('project.registered', $activity->attr('data-event-type'));
    }

    #[Test]
    public function aViewerAlsoSeesTheDashboard(): void
    {
        $luis = $this->registerUser('luis@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $luis, Role::Viewer);
        $this->logIn('luis@example.com');

        $crawler = $this->client->request('GET', '/app/organizations/'.$acme->value);

        self::assertResponseIsSuccessful();
        self::assertSame('viewer', trim($crawler->filter('[data-role]')->text()));
        self::assertCount(0, $crawler->filter('a[data-link="members"]'));
        self::assertCount(0, $crawler->filter('[data-activity]'));
        self::assertCount(1, $crawler->filter('[data-empty-activity]'));
    }

    #[Test]
    public function theTestsAndSecurityStagesAreHonestlyEmptyAndNameTheirRealPhase(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');

        $crawler = $this->client->request('GET', '/app/organizations/'.$acme->value);

        $cards = $crawler->filter('[data-empty-card]');
        self::assertCount(2, $cards);

        $phases = [];
        foreach ($cards as $card) {
            $text = preg_replace('/\s+/', ' ', $card->textContent) ?? '';
            foreach (['Pruebas' => 'Fase 8', 'Seguridad' => 'Fase 9'] as $title => $phase) {
                if (str_contains($text, $title)) {
                    $phases[$title] = str_contains($text, 'Disponible con la '.$phase);
                }
            }
        }

        self::assertSame(['Pruebas' => true, 'Seguridad' => true], $phases);
    }

    #[Test]
    public function withoutRepositoriesTheCodeStageInvitesToSyncOne(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');

        $crawler = $this->client->request('GET', '/app/organizations/'.$acme->value);

        self::assertCount(1, $crawler->filter('[data-stage="code"] [data-empty-code]'));
        self::assertCount(0, $crawler->filter('[data-commits-chart]'));
        self::assertCount(0, $crawler->filter('[data-branch-kind-summary]'));
    }

    #[Test]
    public function aSyncedRepositoryFeedsTheCodeStageTheChartAndTheBranchKinds(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Developer);
        $this->logIn('ana@example.com');
        $projectId = $this->registerProject($acme, 'billing-api');
        $today = new \DateTimeImmutable('today 12:00', new \DateTimeZone('UTC'));
        $this->seed(RepositorySnapshot::synced(
            $acme,
            $projectId,
            [
                new Branch('main', BranchKind::Main, 'a1'),
                new Branch('develop', BranchKind::Develop, 'b2'),
                new Branch('feature/login', BranchKind::Feature, 'c3'),
                new Branch('feature/pagos', BranchKind::Feature, 'd4'),
            ],
            [],
            [
                new CommitSummary('a1', 'Ana', 'Hoy', $today),
                new CommitSummary('b2', 'Ana', 'Hoy también', $today->modify('-1 hour')),
                new CommitSummary('c3', 'Luis', 'Hace tres días', $today->modify('-3 days')),
                new CommitSummary('d4', 'Luis', 'Hace dos meses', $today->modify('-60 days')),
            ],
            $today,
        ));

        $crawler = $this->client->request('GET', '/app/organizations/'.$acme->value);

        self::assertSame('1', trim($crawler->filter('[data-stage="code"] [data-value="repositories"]')->text()));
        self::assertSame('3', trim($crawler->filter('[data-stage="code"] [data-value="commits"]')->text()));
        self::assertSame('4', trim($crawler->filter('[data-stage="code"] [data-value="branches"]')->text()));

        $bars = $crawler->filter('[data-commits-chart] [data-day]');
        self::assertCount(30, $bars);
        self::assertSame($today->format('Y-m-d'), $bars->last()->attr('data-day'));
        self::assertSame('2', $bars->last()->attr('data-count'));

        self::assertSame('2', $crawler->filter('[data-branch-kind-summary] [data-kind="feature"]')->attr('data-count'));
        self::assertSame('1', $crawler->filter('[data-branch-kind-summary] [data-kind="main"]')->attr('data-count'));
        self::assertCount(0, $crawler->filter('[data-branch-kind-summary] [data-kind="hotfix"]'));
    }

    #[Test]
    public function withoutAnalysesTheQualityStageExplainsHowToStart(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');

        $crawler = $this->client->request('GET', '/app/organizations/'.$acme->value);

        self::assertCount(1, $crawler->filter('[data-stage="quality"] [data-empty-quality]'));
        self::assertCount(0, $crawler->filter('[data-stage="quality"] [data-value]'));
    }

    #[Test]
    public function theAnalyzedFilesFeedTheQualityStageAndMarkTheirProject(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Viewer);
        $luis = $this->registerUser('luis@example.com');
        $this->addMember($acme, $luis, Role::Admin);
        $this->logIn('luis@example.com');
        $analyzed = $this->registerProject($acme, 'billing-api');
        $never = $this->registerProject($acme, 'worker');
        $now = new \DateTimeImmutable();
        $analyses = new MongoFileAnalyses($this->documentManager());
        foreach (['src/A.php' => 50, 'src/B.php' => 80] as $path => $score) {
            $report = new AnalysisReport($score, 'Resumen', [new Finding(1, Severity::High, 'T', 'E', 'S')]);
            $analyses->save(FileAnalysis::pending($acme, $analyzed, $path, $now)->completed('sha', 'modelo', $report, $now));
        }
        $this->client->request('GET', '/logout');
        $this->logIn('ana@example.com');

        $crawler = $this->client->request('GET', '/app/organizations/'.$acme->value);

        self::assertStringStartsWith('65', trim($crawler->filter('[data-stage="quality"] [data-value="score"]')->text()));
        self::assertSame('2', trim($crawler->filter('[data-stage="quality"] [data-value="files"]')->text()));
        self::assertSame('2', trim($crawler->filter('[data-stage="quality"] [data-value="high-findings"]')->text()));
        self::assertCount(1, $crawler->filter(\sprintf('[data-project="%s"] [data-quality-bar="on"]', $analyzed->value)));
        self::assertCount(0, $crawler->filter(\sprintf('[data-project="%s"] [data-quality-bar="on"]', $never->value)));
    }

    #[Test]
    public function theOpenIncidentsAreCountedAndTheMostRepeatedComeFirst(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Viewer);
        $repository = new DoctrineIncidentRepository($this->entityManager);
        $ids = [];
        foreach ([['Una <b>rara</b>', 'critical', 1], ['Habitual', 'error', 40]] as [$message, $level, $occurrences]) {
            $report = ErrorReports::at('2026-12-28T10:00:00+00:00', $level, $message);
            $incident = Incident::open(IncidentId::generate(), $acme, ProjectId::generate(), Fingerprint::ofReport($report), $report, $occurrences);
            $repository->save($incident);
            $ids[] = $incident->id()->value;
        }
        $this->logIn('ana@example.com');

        $crawler = $this->client->request('GET', '/app/organizations/'.$acme->value);

        $section = $crawler->filter('section[aria-label="Incidencias abiertas"]');
        self::assertSame('2', trim($section->filter('[data-value="open-incidents"]')->text()));
        self::assertSame('1', trim($section->filter('[data-value="critical-incidents"]')->text()));
        self::assertSame([$ids[1], $ids[0]], $section->filter('[data-incident]')->extract(['data-incident']));
        self::assertSame('/app/organizations/'.$acme->value.'/incidents/'.$ids[1], $section->filter('[data-incident] a')->first()->attr('href'));
        self::assertStringNotContainsString('<b>rara</b>', (string) $this->client->getResponse()->getContent());
    }

    #[Test]
    public function withoutOpenIncidentsTheDashboardSaysSo(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');

        $crawler = $this->client->request('GET', '/app/organizations/'.$acme->value);

        self::assertCount(1, $crawler->filter('[data-no-incidents]'));
    }

    #[Test]
    public function eachProjectShowsItsSyncStatusAndLinksToItsDetail(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');
        $synced = $this->registerProject($acme, 'billing-api');
        $failed = $this->registerProject($acme, 'worker');
        $never = $this->registerProject($acme, 'app-movil');
        $this->seed(RepositorySnapshot::synced($acme, $synced, [], [], [], new \DateTimeImmutable()));
        $this->seed(RepositorySnapshot::failed($acme, $failed, 'Se agotó el límite de peticiones de GitHub.', new \DateTimeImmutable()));

        $crawler = $this->client->request('GET', '/app/organizations/'.$acme->value);

        $statusOf = static fn (ProjectId $id): ?string => $crawler->filter(\sprintf('[data-project="%s"]', $id->value))->attr('data-project-status');
        self::assertSame('synced', $statusOf($synced));
        self::assertSame('failed', $statusOf($failed));
        self::assertSame('none', $statusOf($never));
        self::assertSame(
            '/app/organizations/'.$acme->value.'/projects/'.$synced->value,
            $crawler->filter(\sprintf('[data-project="%s"] a', $synced->value))->attr('href'),
        );
    }

    #[Test]
    public function onlyWhoCanRegisterProjectsSeesTheRegisterButton(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $luis = $this->registerUser('luis@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Developer);
        $this->addMember($acme, $luis, Role::Viewer);

        $this->logIn('ana@example.com');
        $crawler = $this->client->request('GET', '/app/organizations/'.$acme->value);
        self::assertCount(1, $crawler->filter('a[data-link="register-project"]'));

        $this->client->request('GET', '/logout');
        $this->logIn('luis@example.com');
        $crawler = $this->client->request('GET', '/app/organizations/'.$acme->value);
        self::assertCount(0, $crawler->filter('a[data-link="register-project"]'));
    }

    #[Test]
    public function aRepositoryOfAnotherOrganizationDoesNotLeakIntoTheDashboard(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $globex = $this->createOrganization('globex');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');
        $this->seed(RepositorySnapshot::synced(
            $globex,
            ProjectId::generate(),
            [new Branch('main', BranchKind::Main, 'a1')],
            [],
            [new CommitSummary('a1', 'Eva', 'Secreto', new \DateTimeImmutable())],
            new \DateTimeImmutable(),
        ));

        $crawler = $this->client->request('GET', '/app/organizations/'.$acme->value);

        self::assertCount(1, $crawler->filter('[data-stage="code"] [data-empty-code]'));
    }

    #[Test]
    public function aSyncedRepositoryAppearsInTheRecentActivity(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');
        $this->recordEvent(new ProjectEvent(
            $acme,
            ProjectId::generate(),
            ProjectEvent::REPOSITORY_SYNCED,
            ['name' => 'billing-api', 'branches' => 3, 'tags' => 1, 'commits' => 30, 'requestedBy' => $ana->value],
            new \DateTimeImmutable('2026-12-20T10:00:00+00:00'),
        ));

        $crawler = $this->client->request('GET', '/app/organizations/'.$acme->value);

        $activity = $crawler->filter('[data-activity]');
        self::assertCount(1, $activity);
        self::assertStringContainsString('Repositorio sincronizado', $activity->text());
        self::assertSame('repository.synced', $activity->attr('data-event-type'));
        self::assertStringContainsString('billing-api', $activity->text());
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
        $this->logIn('ana@example.com');

        $this->client->request('GET', '/app/organizations/'.$secret->value);
        self::assertResponseStatusCodeSame(403);
        $foreign = (string) $this->client->getResponse()->getContent();

        $crawler = $this->client->request('GET', '/app/organizations/'.OrganizationId::generate()->value);
        self::assertResponseStatusCodeSame(403);
        $nonexistent = (string) $this->client->getResponse()->getContent();

        self::assertCount(1, $crawler->filter('[data-error="403"]'));
        self::assertSame($foreign, $nonexistent);
        self::assertStringNotContainsString('Secreto', $foreign);
    }

    #[Test]
    public function aMalformedIdentifierIsANotFound(): void
    {
        $this->registerUser('ana@example.com');
        $this->logIn('ana@example.com');

        $crawler = $this->client->request('GET', '/app/organizations/no-es-un-uuid');

        self::assertResponseStatusCodeSame(404);
        self::assertCount(1, $crawler->filter('[data-error="404"]'));
    }

    #[Test]
    public function aProjectNameWithMarkupIsEscapedInTheActivity(): void
    {
        $ana = $this->registerUser('ana@example.com');
        $acme = $this->createOrganization('acme');
        $this->addMember($acme, $ana, Role::Admin);
        $this->logIn('ana@example.com');
        $this->apiRequest('POST', '/organizations/'.$acme->value.'/projects', ['name' => '<script>alert(1)</script>', 'repositoryUrl' => 'https://github.com/acme/xss.git']);
        self::assertResponseStatusCodeSame(201);

        $this->client->request('GET', '/app/organizations/'.$acme->value);

        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    private function recordEvent(ProjectEvent $event): void
    {
        (new MongoProjectEventLog($this->documentManager()))->record($event);
    }

    private function seed(RepositorySnapshot $snapshot): void
    {
        (new MongoRepositorySnapshots($this->documentManager()))->save($snapshot);
    }

    private function registerProject(OrganizationId $organizationId, string $name): ProjectId
    {
        $this->apiRequest('POST', '/organizations/'.$organizationId->value.'/projects', ['name' => $name, 'repositoryUrl' => 'https://github.com/acme/'.$name.'.git']);
        self::assertResponseStatusCodeSame(201);

        return ProjectId::fromString((string) $this->jsonResponse()['id']);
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
}
