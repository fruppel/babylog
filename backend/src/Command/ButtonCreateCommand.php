<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\ButtonToken;
use App\Repository\BabyRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Issues the key a hardware button logs diaper changes with. Only the hash is stored, so the token
 * is shown once, here, and cannot be read back later: a lost one is revoked and replaced.
 */
#[AsCommand(
    name: 'app:button:create',
    description: 'Create a token for a hardware button that logs diaper changes for one baby',
)]
class ButtonCreateCommand extends Command
{
    public function __construct(
        private readonly BabyRepository $babies,
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('baby', InputArgument::REQUIRED, 'Id of the baby the button logs for')
            ->addArgument('email', InputArgument::REQUIRED, 'Caregiver the entries are created in the name of')
            ->addOption('label', null, InputOption::VALUE_REQUIRED, 'Where the button is, to tell tokens apart', 'Taster');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $baby = $this->babies->find((int) $input->getArgument('baby'));
        $user = $this->users->findByEmail((string) $input->getArgument('email'));

        if ($baby === null) {
            $io->error(sprintf('No baby with id %s.', $input->getArgument('baby')));

            return Command::FAILURE;
        }
        if ($user === null || !$baby->isCaredForBy($user)) {
            $io->error(sprintf('"%s" is not a caregiver of %s.', $input->getArgument('email'), $baby->getName()));

            return Command::FAILURE;
        }

        $token = bin2hex(random_bytes(32));
        $buttonToken = new ButtonToken($baby, $user, $token, (string) $input->getOption('label'));
        $this->em->persist($buttonToken);
        $this->em->flush();

        $io->success(sprintf('Button token #%d for %s created. It is shown only now:', $buttonToken->getId(), $baby->getName()));
        $output->writeln($token);

        return Command::SUCCESS;
    }
}
