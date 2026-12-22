<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\ButtonToken;
use App\Repository\ButtonTokenRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:button:list',
    description: 'List the hardware button tokens',
)]
class ButtonListCommand extends Command
{
    public function __construct(private readonly ButtonTokenRepository $tokens)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $rows = array_map(static fn (ButtonToken $t): array => [
            $t->getId(),
            $t->getLabel(),
            sprintf('%s (#%d)', $t->getBaby()->getName(), $t->getBaby()->getId()),
            $t->getCreatedBy()->getEmail(),
            $t->getLastUsedAt()?->format('Y-m-d H:i') ?? 'never',
            $t->isValid() ? 'yes' : 'no (creator is no longer a caregiver)',
        ], $this->tokens->findBy([], ['id' => 'ASC']));

        (new SymfonyStyle($input, $output))->table(['Id', 'Label', 'Baby', 'Created by', 'Last used (UTC)', 'Valid'], $rows);

        return Command::SUCCESS;
    }
}
