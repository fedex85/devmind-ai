<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Security;

use App\Identity\Infrastructure\Security\SecurityUser;
use App\Organization\Domain\MembershipRepository;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Expone los permisos de organización a las plantillas (`is_granted('members.manage', organizationId)`).
 *
 * Solo sirve para decidir qué controles se muestran. La autorización real sigue en un único punto,
 * `OrganizationAccess::assertCan`, que aplican los casos de uso (ADR 0004): ocultar un botón nunca
 * sustituye esa comprobación.
 *
 * @extends Voter<string, OrganizationId>
 */
final class OrganizationVoter extends Voter
{
    public function __construct(private readonly MembershipRepository $memberships)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof OrganizationId && null !== Permission::tryFrom($attribute);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        $permission = Permission::tryFrom($attribute);
        if (!$user instanceof SecurityUser || !$subject instanceof OrganizationId || null === $permission) {
            return false;
        }

        $membership = $this->memberships->ofUser($subject, $user->id());

        return null !== $membership && $membership->role()->can($permission);
    }
}
