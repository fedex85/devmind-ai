<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Identity\Application\RegisterUserCommand;
use App\Identity\Application\RegisterUserHandler;
use App\Identity\Domain\UserId;
use App\Identity\Infrastructure\Persistence\Doctrine\DoctrineUserRepository;
use App\Identity\Infrastructure\Security\NativePasswordHasherAdapter;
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

    protected function registerUser(string $email, string $plainPassword): UserId
    {
        $handler = new RegisterUserHandler(
            new DoctrineUserRepository($this->entityManager),
            new NativePasswordHasherAdapter(),
            new SystemClock(),
        );

        return $handler(new RegisterUserCommand($email, $plainPassword));
    }
}
