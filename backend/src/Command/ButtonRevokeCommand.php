<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\ButtonTokenRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:button:revoke',
    description: 'Delete a hardware button token; the button stops working at once',
)]
class ButtonRevokeCommand extends Command
{
    public function __construct(
        private readonly ButtonTokenRepository $tokens,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('id', InputArgument::REQUIRED, 'Id from app:button:list');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $token = $this->tokens->find((int) $input->getArgument('id'));

        if ($token === null) {
            $io->error(sprintf('No button token with id %s.', $input->getArgument('id')));

            return Command::FAILURE;
        }

        $this->em->remove($token);
        $this->em->flush();
        $io->success(sprintf('Button token #%s ("%s") revoked.', $input->getArgument('id'), $token->getLabel()));

        return Command::SUCCESS;
    }
}
