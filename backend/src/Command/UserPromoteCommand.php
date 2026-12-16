<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** The way to the first admin: register in the app, then promote the account from the console. */
#[AsCommand(
    name: 'app:user:promote',
    description: 'Add or remove ROLE_ADMIN from a user',
)]
class UserPromoteCommand extends Command
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'User email address')
            ->addOption('demote', null, InputOption::VALUE_NONE, 'Remove ROLE_ADMIN instead of adding it');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = (string) $input->getArgument('email');
        $demote = (bool) $input->getOption('demote');

        $user = $this->userRepository->findByEmail($email);
        if ($user === null) {
            $io->error(sprintf('No user found with email "%s".', $email));

            return Command::FAILURE;
        }

        if ($user->isAdmin() === !$demote) {
            $io->warning(sprintf('%s %s ROLE_ADMIN.', $user->getEmail(), $demote ? 'does not have' : 'already has'));

            return Command::SUCCESS;
        }

        $user->setAdmin(!$demote);
        $this->em->flush();
        $io->success(sprintf('ROLE_ADMIN %s %s.', $demote ? 'removed from' : 'granted to', $user->getEmail()));

        return Command::SUCCESS;
    }
}
