<?php

declare(strict_types=1);

namespace App\Organization\Application;

use App\Identity\Domain\UserId;
use App\Identity\Domain\UserNotFound;
use App\Identity\Domain\UserRepository;
use App\Organization\Domain\Membership;
use App\Organization\Domain\MembershipId;
use App\Organization\Domain\MembershipRepository;
use App\Organization\Domain\Organization;
use App\Organization\Domain\OrganizationAlreadyExists;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\OrganizationRepository;
use App\Organization\Domain\Role;
use App\Shared\Domain\Clock;
use App\Shared\Domain\TransactionManager;

/**
 * Crear una organización no requiere permisos previos (aún no existe), pero el creador debe ser un
 * usuario real y queda como primer administrador: nunca hay organizaciones huérfanas. La organización y
 * la pertenencia se guardan en una sola transacción, así que no puede quedar una sin la otra.
 */
final readonly class CreateOrganizationHandler
{
    public function __construct(
        private OrganizationRepository $organizations,
        private UserRepository $users,
        private MembershipRepository $memberships,
        private Clock $clock,
        private TransactionManager $transactions,
    ) {
    }

    public function __invoke(CreateOrganizationCommand $command): OrganizationId
    {
        $ownerId = UserId::fromString($command->ownerId);
        if (null === $this->users->ofId($ownerId)) {
            throw UserNotFound::withId($ownerId);
        }

        $now = $this->clock->now();
        $organization = Organization::create(OrganizationId::generate(), $command->name, $command->slug, $now);

        if (null !== $this->organizations->ofSlug($organization->slug())) {
            throw OrganizationAlreadyExists::withSlug($organization->slug());
        }

        $this->transactions->transactional(function () use ($organization, $ownerId, $now): void {
            $this->organizations->save($organization);
            $this->memberships->save(Membership::join(MembershipId::generate(), $organization->id(), $ownerId, Role::Admin, $now));
        });

        return $organization->id();
    }
}
