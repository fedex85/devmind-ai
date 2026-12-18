<?php

declare(strict_types=1);

namespace App\Organization\Domain;

final class OrganizationNotFound extends \DomainException
{
    public static function withId(OrganizationId $id): self
    {
        return new self(\sprintf('No existe la organización %s.', $id));
    }
}
