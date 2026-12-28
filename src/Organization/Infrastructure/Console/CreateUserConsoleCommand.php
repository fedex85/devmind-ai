<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Console;

use App\Identity\Application\RegisterUserCommand;
use App\Identity\Application\RegisterUserHandler;
use App\Identity\Domain\PasswordPolicy;
use App\Identity\Domain\User;
use App\Identity\Domain\UserAlreadyRegistered;
use App\Organization\Application\CreateOrganizationCommand;
use App\Organization\Application\CreateOrganizationHandler;
use App\Organization\Domain\Organization;
use App\Organization\Domain\OrganizationAlreadyExists;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\OrganizationRepository;
use App\Shared\Domain\TransactionManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Crea un usuario desde la terminal y, si se pide, su primera organización con él como administrador.
 *
 * Es la forma de arrancar un entorno nuevo, porque la web aún no tiene registro público. La contraseña
 * solo se pide de forma interactiva y oculta: nunca como argumento, para que no quede en el historial
 * de la terminal ni en la lista de procesos.
 */
#[AsCommand(name: 'app:user:create', description: 'Crea un usuario y, opcionalmente, su primera organización como administrador')]
final class CreateUserConsoleCommand extends Command
{
    public function __construct(
        private readonly RegisterUserHandler $registerUser,
        private readonly CreateOrganizationHandler $createOrganization,
        private readonly OrganizationRepository $organizations,
        private readonly TransactionManager $transactions,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Email del usuario')
            ->addOption('organization', 'o', InputOption::VALUE_REQUIRED, 'Nombre de la organización que se crea con el usuario como administrador')
            ->addOption('slug', null, InputOption::VALUE_REQUIRED, 'Slug de la organización (por defecto, derivado del nombre)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!$input->isInteractive()) {
            $io->error('Este comando pide la contraseña de forma interactiva y no puede ejecutarse con --no-interaction.');

            return Command::FAILURE;
        }

        $email = (string) $input->getArgument('email');
        $organizationName = $input->getOption('organization');
        $organizationName = \is_string($organizationName) ? $organizationName : null;
        $slugOption = $input->getOption('slug');

        try {
            // Se valida todo antes de crear nada para no dejar un usuario sin la organización pedida.
            $email = User::normalizeEmail($email);
            $slug = null === $organizationName ? null : $this->validatedSlug($organizationName, \is_string($slugOption) ? $slugOption : null);

            $password = (string) $io->askHidden(\sprintf('Contraseña (de %d a %d caracteres)', PasswordPolicy::MIN_LENGTH, PasswordPolicy::MAX_LENGTH));
            $confirmation = (string) $io->askHidden('Repite la contraseña');
            if (!hash_equals($password, $confirmation)) {
                $io->error('Las contraseñas no coinciden.');

                return Command::FAILURE;
            }

            // Usuario y organización en una sola transacción: si la organización falla, el usuario tampoco queda creado.
            $this->transactions->transactional(function () use ($email, $password, $organizationName, $slug): void {
                $userId = ($this->registerUser)(new RegisterUserCommand($email, $password));
                if (null !== $organizationName) {
                    ($this->createOrganization)(new CreateOrganizationCommand($userId->value, $organizationName, $slug));
                }
            });
        } catch (UserAlreadyRegistered|OrganizationAlreadyExists|\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(null === $slug
            ? \sprintf('Usuario %s creado. Ya puede entrar en /login.', $email)
            : \sprintf('Usuario %s creado como administrador de la organización «%s» (%s). Ya puede entrar en /login.', $email, $organizationName, $slug));

        return Command::SUCCESS;
    }

    private function validatedSlug(string $organizationName, ?string $slugOption): string
    {
        $slug = $slugOption ?? (new AsciiSlugger())->slug($organizationName)->lower()->toString();

        // Reutiliza las reglas del dominio sin guardar nada.
        Organization::create(OrganizationId::generate(), $organizationName, $slug, new \DateTimeImmutable());

        if (null !== $this->organizations->ofSlug($slug)) {
            throw OrganizationAlreadyExists::withSlug($slug);
        }

        return $slug;
    }
}
