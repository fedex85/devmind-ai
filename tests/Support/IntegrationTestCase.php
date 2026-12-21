<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Git\Infrastructure\Persistence\Mongo\Document\RepositorySnapshotDocument;
use App\Project\Infrastructure\Persistence\Mongo\Document\ProjectEventDocument;
use Doctrine\ODM\MongoDB\DocumentManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Base de las pruebas de integración: usa PostgreSQL y MongoDB reales (bases `*_test`) y las deja limpias en cada prueba.
 */
abstract class IntegrationTestCase extends KernelTestCase
{
    protected EntityManagerInterface $entityManager;
    protected DocumentManager $documentManager;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();

        $container = self::getContainer();

        $orm = $container->get('doctrine');
        $odm = $container->get('doctrine_mongodb');
        if (!$orm instanceof ManagerRegistry || !$odm instanceof ManagerRegistry) {
            throw new \LogicException('Los registros de Doctrine ORM/ODM no están disponibles en el contenedor de pruebas.');
        }

        $entityManager = $orm->getManager();
        $documentManager = $odm->getManager();
        if (!$entityManager instanceof EntityManagerInterface || !$documentManager instanceof DocumentManager) {
            throw new \LogicException('No se pudo obtener el EntityManager o el DocumentManager por defecto.');
        }

        $this->entityManager = $entityManager;
        $this->documentManager = $documentManager;

        $schemaTool = new SchemaTool($entityManager);
        $schemaTool->dropDatabase();
        $schemaTool->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        $documentManager->getDocumentCollection(ProjectEventDocument::class)->deleteMany([]);
        $documentManager->getDocumentCollection(RepositorySnapshotDocument::class)->deleteMany([]);
    }
}
