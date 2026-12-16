<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Baby;
use App\Entity\User;
use App\Import\BabyplusImporter;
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
 * A console command rather than a migration: the export is one family's data and has no place in
 * the repository. The file is read from a path or from stdin ("-"), which is how it reaches the
 * production container without being copied into it.
 */
#[AsCommand(
    name: 'app:import:babyplus',
    description: 'Import breastfeedings and weights from a Baby+ JSON export into one of a user\'s babies',
)]
class ImportBabyplusCommand extends Command
{
    private const CREATE = 'new';

    public function __construct(
        private readonly UserRepository $users,
        private readonly BabyRepository $babies,
        private readonly BabyplusImporter $importer,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('file', InputArgument::REQUIRED, 'Path to the export, or "-" for stdin')
            ->addArgument('email', InputArgument::REQUIRED, 'The account the baby belongs to')
            ->addOption('baby', null, InputOption::VALUE_REQUIRED, sprintf('ID of one of the account\'s babies, or "%s" to create the export\'s baby', self::CREATE))
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Report what would be imported without writing anything');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $file = (string) $input->getArgument('file');
        $dryRun = (bool) $input->getOption('dry-run');

        $user = $this->users->findByEmail((string) $input->getArgument('email'));
        if ($user === null) {
            $io->error(sprintf('No user found with email "%s".', $input->getArgument('email')));

            return Command::FAILURE;
        }

        $json = $file === '-' ? stream_get_contents(STDIN) : @file_get_contents($file);
        if ($json === false) {
            $io->error(sprintf('Cannot read "%s".', $file));

            return Command::FAILURE;
        }

        try {
            $data = BabyplusImporter::parse($json);
            $profile = BabyplusImporter::profile($data);
        } catch (\InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $choice = $this->chooseBaby($input, $io, $user, $profile);
        if ($choice === null) {
            return Command::FAILURE;
        }

        if ($choice === self::CREATE) {
            $baby = new Baby($profile['name'], $profile['birthDate'], $user);
            $baby->setSex($profile['sex']);
            $baby->setBirthWeight($profile['birthWeight']);
            $io->text(sprintf('Creating %s, born %s.', $profile['name'], $profile['birthDate']->format('Y-m-d')));
        } else {
            $baby = $choice;
        }

        // All or nothing: a failed run must not leave a new baby, or half an export, behind — the
        // rerun would then create a second baby or skip what it thinks is already there.
        $result = $this->em->wrapInTransaction(function () use ($baby, $choice, $data, $user, $dryRun) {
            if ($choice === self::CREATE && !$dryRun) {
                $this->em->persist($baby);
                $this->em->flush();
            }

            return $this->importer->import($data, $baby, $user, $dryRun);
        });

        $io->success(sprintf(
            '%s %d feedings and %d weights into %s. Skipped: %d already imported, %d overlapping a feeding already in Babylog.',
            $dryRun ? 'Would import' : 'Imported',
            $result->feedings,
            $result->weights,
            $baby->getName(),
            $result->alreadyImported,
            $result->overlapping,
        ));

        return Command::SUCCESS;
    }

    /**
     * @param array{name: string, birthDate: \DateTimeImmutable, birthWeight: ?int} $profile
     * @return Baby|self::CREATE|null null when no baby could be chosen
     */
    private function chooseBaby(InputInterface $input, SymfonyStyle $io, User $user, array $profile): Baby|string|null
    {
        $babies = $this->babies->caredForBy($user);
        $option = $input->getOption('baby');

        if ($option === self::CREATE) {
            return self::CREATE;
        }
        if ($option !== null) {
            foreach ($babies as $baby) {
                if ((string) $baby->getId() === $option) {
                    return $baby;
                }
            }
            $io->error(sprintf('%s has no baby with ID %s.', $user->getEmail(), $option));
            $this->listBabies($io, $babies);

            return null;
        }

        if (!$input->isInteractive() || $input->getArgument('file') === '-') {
            $io->error('Choose the baby with --baby: stdin carries the export, so there is no prompt.');
            $this->listBabies($io, $babies);

            return null;
        }

        $choices = [];
        foreach ($babies as $baby) {
            $choices[(string) $baby->getId()] = sprintf('%s, born %s', $baby->getName(), $baby->getBirthDate()->format('Y-m-d'));
        }
        $choices[self::CREATE] = sprintf('Create %s, born %s', $profile['name'], $profile['birthDate']->format('Y-m-d'));

        $answer = (string) $io->choice(sprintf('Import into which of %s\'s babies?', $user->getEmail()), $choices);

        foreach ($babies as $baby) {
            if ((string) $baby->getId() === $answer) {
                return $baby;
            }
        }

        return self::CREATE;
    }

    /** @param list<Baby> $babies */
    private function listBabies(SymfonyStyle $io, array $babies): void
    {
        $rows = array_map(static fn (Baby $b): array => [$b->getId(), $b->getName(), $b->getBirthDate()->format('Y-m-d')], $babies);
        $rows[] = [self::CREATE, '(create the export\'s baby)', ''];
        $io->table(['--baby', 'Name', 'Born'], $rows);
    }
}
