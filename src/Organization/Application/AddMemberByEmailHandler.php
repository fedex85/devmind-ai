<?php

declare(strict_types=1);

namespace App\Organization\Application;

use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Identity\Domain\UserNotFound;
use App\Identity\Domain\UserRepository;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;

/**
 * Caso de uso (command): añade a la organización a un usuario ya registrado, identificado por su email.
 *
 * La autorización va antes de buscar el email: quien no puede gestionar miembros no averigua si un
 * email está registrado. Un administrador sí lo averigua (UserNotFound), a cambio de una interfaz usable.
 */
final readonly class AddMemberByEmailHandler
{
    public function __construct(
        private OrganizationAccess $access,
        private UserRepository $users,
        private AddMemberHandler $addMember,
    ) {
    }

    public function __invoke(AddMemberByEmailCommand $command): void
    {
        $this->access->assertCan(
            OrganizationId::fromString($command->organizationId),
            UserId::fromString($command->actorId),
            Permission::ManageMembers,
        );

        $email = User::normalizeEmail($command->email);
        $user = $this->users->ofEmail($email) ?? throw UserNotFound::withEmail($email);

        ($this->addMember)(new AddMemberCommand($command->actorId, $command->organizationId, $user->id()->value, $command->role));
    }
}
