<?php

declare(strict_types=1);

namespace App\Incident\Infrastructure\Persistence\Doctrine;

use App\Incident\Domain\Fingerprint;
use App\Incident\Domain\Incident;
use App\Incident\Domain\IncidentAlreadyExists;
use App\Incident\Domain\IncidentId;
use App\Incident\Domain\IncidentRepository;
use App\Incident\Domain\IncidentStatus;
use App\Incident\Domain\Severity;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;

final readonly class DoctrineIncidentRepository implements IncidentRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function save(Incident $incident): void
    {
        try {
            $this->entityManager->persist($incident);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            throw IncidentAlreadyExists::create();
        }
    }

    public function ofId(OrganizationId $organizationId, IncidentId $id): ?Incident
    {
        return $this->entityManager->getRepository(Incident::class)->findOneBy([
            'organizationId' => $organizationId,
            'id' => $id,
        ]);
    }

    public function ofOrganization(OrganizationId $organizationId, ?IncidentStatus $status, ?ProjectId $projectId, int $limit): array
    {
        $criteria = ['organizationId' => $organizationId];
        if (null !== $status) {
            $criteria['status'] = $status;
        }
        if (null !== $projectId) {
            $criteria['projectId'] = $projectId;
        }

        // `open` va antes que `resolved` por orden alfabético; el id desempata para que el orden sea estable.
        return $this->entityManager->getRepository(Incident::class)
            ->findBy($criteria, ['status' => 'ASC', 'lastSeenAt' => 'DESC', 'id' => 'ASC'], $limit);
    }

    public function openBySeverity(OrganizationId $organizationId): array
    {
        /** @var list<array{severity: Severity, total: int|string}> $rows */
        $rows = $this->entityManager->getRepository(Incident::class)->createQueryBuilder('i')
            ->select('i.severity AS severity', 'COUNT(i.id) AS total')
            ->where('i.organizationId = :organizationId')
            ->andWhere('i.status = :status')
            ->setParameter('organizationId', $organizationId, 'organization_id')
            ->setParameter('status', IncidentStatus::Open)
            ->groupBy('i.severity')
            ->getQuery()
            ->getResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['severity']->value] = (int) $row['total'];
        }

        return $counts;
    }

    public function mostRepeatedOpen(OrganizationId $organizationId, int $limit): array
    {
        return $this->entityManager->getRepository(Incident::class)->findBy(
            ['organizationId' => $organizationId, 'status' => IncidentStatus::Open],
            ['occurrences' => 'DESC', 'lastSeenAt' => 'DESC', 'id' => 'ASC'],
            $limit,
        );
    }

    public function solvedLike(Incident $incident, int $limit): array
    {
        /** @var list<Incident> $solved */
        $solved = $this->entityManager->getRepository(Incident::class)->createQueryBuilder('i')
            ->where('i.organizationId = :organizationId')
            ->andWhere('i.exceptionClass = :exceptionClass')
            ->andWhere('i.status = :status')
            ->andWhere('i.resolution IS NOT NULL')
            ->andWhere('i.id <> :id')
            ->setParameter('organizationId', $incident->organizationId(), 'organization_id')
            ->setParameter('exceptionClass', $incident->exceptionClass())
            ->setParameter('status', IncidentStatus::Resolved)
            ->setParameter('id', $incident->id(), 'incident_id')
            ->orderBy('i.lastSeenAt', 'DESC')
            ->addOrderBy('i.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $solved;
    }

    public function lockByFingerprint(OrganizationId $organizationId, ProjectId $projectId, Fingerprint $fingerprint): ?Incident
    {
        $incident = $this->entityManager->getRepository(Incident::class)->createQueryBuilder('i')
            ->where('i.organizationId = :organizationId')
            ->andWhere('i.projectId = :projectId')
            ->andWhere('i.fingerprint = :fingerprint')
            ->setParameter('organizationId', $organizationId, 'organization_id')
            ->setParameter('projectId', $projectId, 'project_id')
            ->setParameter('fingerprint', $fingerprint->value)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            // Si la entidad ya estaba en memoria, se recarga con lo que haya guardado otro proceso.
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();

        return $incident instanceof Incident ? $incident : null;
    }
}
