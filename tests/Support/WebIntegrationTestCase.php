<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Identity\Application\RegisterUserCommand;
use App\Identity\Application\RegisterUserHandler;
use App\Identity\Domain\UserId;
use App\Identity\Infrastructure\Persistence\Doctrine\DoctrineUserRepository;
use App\Identity\Infrastructure\Security\NativePasswordHasherAdapter;
use App\Organization\Domain\Membership;
use App\Organization\Domain\MembershipId;
use App\Organization\Domain\Organization;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Role;
use App\Organization\Infrastructure\Persistence\Doctrine\DoctrineMembershipRepository;
use App\Organization\Infrastructure\Persistence\Doctrine\DoctrineOrganizationRepository;
use App\Shared\Infrastructure\SystemClock;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Base de las pruebas funcionales con base de datos real (PostgreSQL `*_test`), limpia en cada prueba.
 *
 * El cliente no reinicia el kernel entre peticiones: así la sesión, la conexión y el contador del
 * limitador de intentos viven durante toda la prueba, como en un navegador real.
 */
abstract class WebIntegrationTestCase extends WebTestCase
{
    protected const PASSWORD = 'una contraseña larga y segura';

    protected KernelBrowser $client;
    protected EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->client->followRedirects(false);

        $orm = self::getContainer()->get('doctrine');
        if (!$orm instanceof ManagerRegistry) {
            throw new \LogicException('El registro de Doctrine ORM no está disponible en el contenedor de pruebas.');
        }

        $entityManager = $orm->getManager();
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException('No se pudo obtener el EntityManager por defecto.');
        }

        $this->entityManager = $entityManager;

        // El contador del límite de intentos vive en caché (disco): se limpia para que una prueba no afecte a otra.
        $rateLimiterCache = self::getContainer()->get('cache.rate_limiter');
        if (!$rateLimiterCache instanceof CacheItemPoolInterface) {
            throw new \LogicException('La caché del limitador de intentos no está disponible en el contenedor de pruebas.');
        }
        $rateLimiterCache->clear();

        $schemaTool = new SchemaTool($entityManager);
        $schemaTool->dropDatabase();
        $schemaTool->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
    }

    protected function registerUser(string $email, string $plainPassword = self::PASSWORD): UserId
    {
        $handler = new RegisterUserHandler(
            new DoctrineUserRepository($this->entityManager),
            new NativePasswordHasherAdapter(),
            new SystemClock(),
        );

        return $handler(new RegisterUserCommand($email, $plainPassword));
    }

    protected function createOrganization(string $slug): OrganizationId
    {
        $id = OrganizationId::generate();
        (new DoctrineOrganizationRepository($this->entityManager))->save(Organization::create($id, ucfirst($slug), $slug, new \DateTimeImmutable()));

        return $id;
    }

    protected function addMember(OrganizationId $organizationId, UserId $userId, Role $role): void
    {
        (new DoctrineMembershipRepository($this->entityManager))
            ->save(Membership::join(MembershipId::generate(), $organizationId, $userId, $role, new \DateTimeImmutable()));
    }

    protected function logIn(string $email, string $password = self::PASSWORD): void
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm('Entrar', ['_username' => $email, '_password' => $password]);
    }

    protected function switchUser(string $email): void
    {
        $this->client->request('GET', '/logout');
        $this->logIn($email);
    }

    /**
     * Abre la página y devuelve el token CSRF del formulario que envía a `$formAction`.
     */
    protected function csrfToken(string $uri, string $formAction): string
    {
        $crawler = $this->client->request('GET', $uri);

        return (string) $crawler->filter(\sprintf('form[action="%s"] input[name="_csrf_token"]', $formAction))->attr('value');
    }

    /**
     * @param array<string, mixed>|null $body
     */
    protected function apiRequest(string $method, string $uri, ?array $body = null): void
    {
        $this->client->request(
            $method,
            $uri,
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: null === $body ? null : json_encode($body, \JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function jsonResponse(): array
    {
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);

        return $payload;
    }
}
