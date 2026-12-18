<?php

declare(strict_types=1);

namespace App\Organization\Application;

use App\Organization\Domain\Organization;
use App\Organization\Domain\OrganizationAlreadyExists;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\OrganizationRepository;
use App\Shared\Domain\Clock;

final readonly class CreateOrganizationHandler
{
    public function __construct(
        private OrganizationRepository $organizations,
        private Clock $clock,
    ) {
    }

    public function __invoke(CreateOrganizationCommand $command): OrganizationId
    {
        $organization = Organization::create(
            OrganizationId::generate(),
            $command->name,
            $command->slug,
            $this->clock->now(),
        );

        if (null !== $this->organizations->ofSlug($organization->slug())) {
            throw OrganizationAlreadyExists::withSlug($organization->slug());
        }

        $this->organizations->save($organization);

        return $organization->id();
    }
}
