<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Incident\Domain\ErrorOccurrences;
use App\Incident\Domain\ErrorReport;
use App\Incident\Domain\EventId;
use App\Incident\Domain\Fingerprint;
use App\Incident\Domain\Incident;
use App\Incident\Domain\IncidentId;
use App\Incident\Domain\IncidentStatus;
use App\Incident\Domain\SolutionSuggestion;
use App\Incident\Domain\SolutionSuggestions;
use App\Incident\Domain\Suggestion;
use App\Incident\Infrastructure\Messaging\SuggestSolutionMessage;
use App\Incident\Infrastructure\Persistence\Doctrine\DoctrineIncidentRepository;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectId;
use App\Project\Infrastructure\Persistence\Doctrine\DoctrineProjectRepository;
use App\Tests\Support\WebIntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class IncidentsPageTest extends WebIntegrationTestCase
{
    private OrganizationId $acme;
    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->acme = $this->createOrganization('acme');
        foreach ([Role::Admin, Role::Developer, Role::Viewer] as $role) {
            $this->addMember($this->acme, $this->registerUser($role->value.'@example.com'), $role);
        }
        $this->project = Project::register(ProjectId::generate(), $this->acme, 'billing-api', 'https://github.com/acme/billing-api', new \DateTimeImmutable());
        (new DoctrineProjectRepository($this->entityManager))->save($this->project);
        $this->logIn('developer@example.com');
    }

    #[Test]
    public function theSidebarLeadsToTheListOfIncidents(): void
    {
        $incident = $this->incident('Pedido 42 no encontrado');

        $crawler = $this->client->request('GET', $this->listUrl());

        self::assertResponseIsSuccessful();
        self::assertSame('incidents', $crawler->filter('nav a[aria-current="page"]')->attr('data-link'));
        self::assertSame($this->listUrl(), $crawler->filter('nav a[data-link="incidents"]')->attr('href'));
        $row = $crawler->filter('[data-incident]');
        self::assertCount(1, $row);
        self::assertStringContainsString('Pedido 42 no encontrado', $row->text());
        self::assertStringContainsString('billing-api', $row->text());
        self::assertCount(1, $row->filter('[data-severity="critical"]'));
        self::assertSame($this->detailUrl($incident), $row->filter('a')->attr('href'));
    }

    #[Test]
    public function withoutIncidentsThePageExplainsHowToReceiveErrors(): void
    {
        $crawler = $this->client->request('GET', $this->listUrl());

        self::assertCount(1, $crawler->filter('[data-empty-state]'));
        self::assertCount(0, $crawler->filter('[data-incident]'));
    }

    #[Test]
    public function theFiltersComeFromTheUrl(): void
    {
        $this->incident('Abierta');
        $resolved = $this->incident('Resuelta');
        $resolved->resolve(new \DateTimeImmutable());
        $this->repository()->save($resolved);

        $crawler = $this->client->request('GET', $this->listUrl().'?status=resolved&project='.$this->project->id()->value);
        self::assertCount(1, $crawler->filter('[data-incident]'));
        self::assertStringContainsString('Resuelta', $crawler->filter('[data-incident]')->text());
        self::assertCount(1, $crawler->filter('select[name="status"] option[value="resolved"][selected]'));
        self::assertCount(1, $crawler->filter('select[name="project"] option[value="'.$this->project->id()->value.'"][selected]'));

        $crawler = $this->client->request('GET', $this->listUrl().'?status=inventado&project=x');
        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('[data-incident]'));
    }

    #[Test]
    public function aFilterWithoutResultsDoesNotSayThatThereAreNoIncidents(): void
    {
        $this->incident('Abierta');

        $crawler = $this->client->request('GET', $this->listUrl().'?status=resolved');

        self::assertCount(0, $crawler->filter('[data-empty-state]'));
        self::assertCount(1, $crawler->filter('[data-no-results]'));
    }

    #[Test]
    public function theDetailShowsTheOccurrencesWithTheirTraceEscaped(): void
    {
        $incident = $this->incident('<script>alert(1)</script>');

        $crawler = $this->client->request('GET', $this->detailUrl($incident));

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('App\OrderNotFound', $crawler->filter('h1')->text());
        self::assertCount(1, $crawler->filter('[data-occurrence]'));
        self::assertStringContainsString('#0 {main}', $crawler->filter('[data-occurrence] pre')->text());
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    #[Test]
    public function aDeveloperResolvesAnIncidentAndTheButtonDisappears(): void
    {
        $incident = $this->incident('Pedido 42 no encontrado');
        $token = $this->csrfToken($this->detailUrl($incident), $this->detailUrl($incident).'/resolve');

        $this->client->request('POST', $this->detailUrl($incident).'/resolve', ['_csrf_token' => $token, 'resolution' => 'Se <b>validó</b> el pedido.']);

        self::assertResponseStatusCodeSame(303);
        self::assertStringEndsWith($this->detailUrl($incident), (string) $this->client->getResponse()->headers->get('Location'));
        self::assertSame(IncidentStatus::Resolved, $this->statusOf($incident));
        $crawler = $this->client->request('GET', $this->detailUrl($incident));
        self::assertCount(1, $crawler->filter('[data-status="resolved"]'));
        self::assertCount(0, $crawler->filter('form[action$="/resolve"]'));
        self::assertStringContainsString('Se <b>validó</b> el pedido.', $crawler->filter('[data-resolution]')->text());
    }

    #[Test]
    public function aDeveloperAsksForASuggestionAndSeesItInProgress(): void
    {
        $incident = $this->incident('Pedido 42 no encontrado');
        $token = $this->csrfToken($this->detailUrl($incident), $this->detailUrl($incident).'/suggestion');

        $this->client->request('POST', $this->detailUrl($incident).'/suggestion', ['_csrf_token' => $token]);

        self::assertResponseStatusCodeSame(303);
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        $sent = array_values($transport->getSent());
        self::assertCount(1, $sent);
        $message = $sent[0]->getMessage();
        self::assertInstanceOf(SuggestSolutionMessage::class, $message);
        self::assertSame($incident->id()->value, $message->incidentId);

        $crawler = $this->client->request('GET', $this->detailUrl($incident));
        self::assertCount(1, $crawler->filter('[data-suggestion-pending]'));
        self::assertCount(1, $crawler->filter('form[action$="/suggestion"] button[disabled]'));
    }

    #[Test]
    public function theSuggestionIsShownEscapedWithTheIncidentsItWasBasedOn(): void
    {
        $incident = $this->incident('Pedido 42 no encontrado');
        $solved = $this->incident('Pedido perdido');
        $now = new \DateTimeImmutable();
        $this->suggestions()->save(SolutionSuggestion::pending($this->acme, $incident->id(), $now)
            ->completed('modelo-x', new Suggestion('<script>alert(1)</script>', ['Primer paso', 'Segundo paso']), [$solved->id()], $now));

        $crawler = $this->client->request('GET', $this->detailUrl($incident));

        self::assertCount(2, $crawler->filter('[data-suggestion] ol li'));
        self::assertStringContainsString('modelo-x', $crawler->filter('[data-suggestion]')->text());
        self::assertCount(1, $crawler->filter('[data-suggestion] a[href="'.$this->detailUrl($solved).'"]'));
        self::assertStringNotContainsString('<script>alert(1)</script>', (string) $this->client->getResponse()->getContent());
    }

    #[Test]
    public function aFailedSuggestionSaysWhyAndCanBeAskedAgain(): void
    {
        $incident = $this->incident('Pedido 42 no encontrado');
        $now = new \DateTimeImmutable();
        $this->suggestions()->save(SolutionSuggestion::pending($this->acme, $incident->id(), $now)->failed('Se alcanzó el límite.', $now));

        $crawler = $this->client->request('GET', $this->detailUrl($incident));

        self::assertStringContainsString('Se alcanzó el límite.', $crawler->filter('[data-suggestion-error]')->text());
        self::assertCount(0, $crawler->filter('form[action$="/suggestion"] button[disabled]'));
    }

    #[Test]
    public function aViewerSeesTheIncidentButCannotResolveIt(): void
    {
        $incident = $this->incident('Pedido 42 no encontrado');
        // El token CSRF es de sesión y al lector no se le muestra: lo toma de otra organización donde sí puede resolver.
        $other = $this->createOrganization('otra');
        $luis = $this->registerUser('luis@example.com');
        $this->addMember($this->acme, $luis, Role::Viewer);
        $this->addMember($other, $luis, Role::Developer);
        $foreign = $this->incident('Otro error', $other);
        $this->client->request('GET', '/logout');
        $this->logIn('luis@example.com');

        $crawler = $this->client->request('GET', $this->detailUrl($incident));
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('main form'));

        foreach (['/resolve', '/suggestion'] as $action) {
            $token = $this->csrfToken($this->detailUrl($foreign, $other), $this->detailUrl($foreign, $other).$action);
            $this->client->request('POST', $this->detailUrl($incident).$action, ['_csrf_token' => $token]);
            self::assertResponseStatusCodeSame(403);
        }
        self::assertSame(IncidentStatus::Open, $this->statusOf($incident));
    }

    #[Test]
    public function aPostWithoutAValidCsrfTokenResolvesNothing(): void
    {
        $incident = $this->incident('Pedido 42 no encontrado');

        foreach (['/resolve', '/suggestion'] as $action) {
            $this->client->request('POST', $this->detailUrl($incident).$action, ['_csrf_token' => 'inventado']);
            self::assertResponseStatusCodeSame(403);
        }

        self::assertNull($this->suggestions()->ofIncident($this->acme, $incident->id()));
        self::assertSame(IncidentStatus::Open, $this->statusOf($incident));
    }

    #[Test]
    public function aForeignOrganizationIs403AndAForeignIncidentIs404(): void
    {
        $other = $this->createOrganization('otra');
        $foreign = $this->incident('Secreto ajeno', $other);

        $this->client->request('GET', '/app/organizations/'.$other->value.'/incidents');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', $this->detailUrl($foreign, $this->acme));
        self::assertResponseStatusCodeSame(404);
        self::assertStringNotContainsString('Secreto ajeno', (string) $this->client->getResponse()->getContent());
    }

    private function incident(string $message, ?OrganizationId $organizationId = null): Incident
    {
        $organizationId ??= $this->acme;
        $report = ErrorReport::create(EventId::generate(), 'critical', 'App\OrderNotFound', $message, 'src/Order.php', 12, '#0 {main}', 'prod', new \DateTimeImmutable());
        $fingerprint = Fingerprint::ofReport($report);
        $incident = Incident::open(IncidentId::generate(), $organizationId, $this->project->id(), $fingerprint, $report, 1);
        $this->repository()->save($incident);

        $occurrences = self::getContainer()->get(ErrorOccurrences::class);
        self::assertInstanceOf(ErrorOccurrences::class, $occurrences);
        $occurrences->save($organizationId, $this->project->id(), $fingerprint, $report);

        return $incident;
    }

    private function statusOf(Incident $incident): ?IncidentStatus
    {
        $this->entityManager->clear();

        return $this->repository()->ofId($this->acme, $incident->id())?->status();
    }

    private function suggestions(): SolutionSuggestions
    {
        $suggestions = self::getContainer()->get(SolutionSuggestions::class);
        self::assertInstanceOf(SolutionSuggestions::class, $suggestions);

        return $suggestions;
    }

    private function repository(): DoctrineIncidentRepository
    {
        return new DoctrineIncidentRepository($this->entityManager);
    }

    /**
     * @return non-empty-string
     */
    private function listUrl(): string
    {
        return '/app/organizations/'.$this->acme->value.'/incidents';
    }

    /**
     * @return non-empty-string
     */
    private function detailUrl(Incident $incident, ?OrganizationId $organizationId = null): string
    {
        return '/app/organizations/'.($organizationId ?? $this->acme)->value.'/incidents/'.$incident->id()->value;
    }
}
