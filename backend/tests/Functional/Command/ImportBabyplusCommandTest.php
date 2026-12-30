<?php

declare(strict_types=1);

namespace App\Tests\Functional\Command;

use App\Entity\Baby;
use App\Entity\Feeding;
use App\Entity\User;
use App\Entity\WeightEntry;
use App\Tests\Functional\ApiTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * app:import:babyplus against a small made-up export in the shape Baby+ writes. It is run by hand
 * on the server, more than once as new exports come in, so a second run adding nothing is as
 * important as the first one adding everything.
 */
final class ImportBabyplusCommandTest extends ApiTestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = tempnam(sys_get_temp_dir(), 'babyplus');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    public function testItImportsFeedingsAndWeightsIntoTheChosenBaby(): void
    {
        $user = $this->createUser();
        $baby = $this->createBaby($user, 'Tom', '2026-12-01');

        $tester = $this->import($this->export(), ['--baby' => (string) $baby->getId()]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        $feedings = $this->feedingsOf($baby);
        self::assertCount(2, $feedings);

        // 06:17:50.892 +01:00 is 05:17:50 UTC; the end follows from the seconds on each side.
        $first = $feedings[0];
        self::assertSame('2026-12-03 05:17:50', $first->getStartedAt()->format('Y-m-d H:i:s'));
        self::assertSame(600, $first->secondsOn(Feeding::LEFT, new \DateTimeImmutable()));
        self::assertSame(300, $first->secondsOn(Feeding::RIGHT, new \DateTimeImmutable()));
        self::assertSame('2026-12-03 05:32:50', $first->getEndedAt()?->format('Y-m-d H:i:s'));
        // Started left, used both: it ended on the right, so the next one is suggested left.
        self::assertSame(Feeding::RIGHT, $first->getLastSide());
        self::assertSame(Feeding::RIGHT, $feedings[1]->getLastSide());
        self::assertSame($user->getId(), $first->getCreatedBy()?->getId());

        $weights = $this->em->getRepository(WeightEntry::class)->findBy(['baby' => $baby->getId()], ['measuredAt' => 'ASC']);
        self::assertSame([3070, 2940], array_map(static fn (WeightEntry $w): int => $w->getGrams(), $weights));
    }

    public function testASecondImportOfALaterExportAddsOnlyWhatIsNew(): void
    {
        $baby = $this->createBaby($this->createUser());
        $this->import($this->export(), ['--baby' => (string) $baby->getId()]);

        $later = $this->export();
        $later['baby_nursingfeed'][] = $this->feed(3, '2026-12-04T09:00:00.000+01:00', 0, 420, 'right', 'right');
        $tester = $this->import($later, ['--baby' => (string) $baby->getId()]);

        self::assertStringContainsString('Imported 1 feedings and 0 weights', $this->display($tester));
        self::assertStringContainsString('4 already imported', $this->display($tester));
        self::assertCount(3, $this->feedingsOf($baby));
    }

    public function testAnImportedEntryDeletedInBabylogDoesNotComeBack(): void
    {
        $baby = $this->createBaby($this->createUser());
        $this->import($this->export(), ['--baby' => (string) $baby->getId()]);

        $this->em->remove($this->feedingsOf($baby)[0]);
        $this->em->flush();
        $this->import($this->export(), ['--baby' => (string) $baby->getId()]);

        self::assertCount(1, $this->feedingsOf($baby));
    }

    public function testAFeedingAlreadyLoggedInBabylogIsNotImportedTwice(): void
    {
        $user = $this->createUser();
        $baby = $this->createBaby($user);
        // The same feeding, tapped in Babylog a few seconds after it was started in Baby+.
        $this->em->persist(Feeding::manualBreast($baby, new \DateTimeImmutable('2026-12-03 05:18:00'), 900, 0, Feeding::LEFT, $user));
        $this->em->flush();

        $tester = $this->import($this->export(), ['--baby' => (string) $baby->getId()]);

        self::assertStringContainsString('1 overlapping', $this->display($tester));
        self::assertCount(2, $this->feedingsOf($baby));
    }

    public function testABottleGivenDuringABreastfeedingDoesNotKeepItOut(): void
    {
        $user = $this->createUser();
        $baby = $this->createBaby($user);
        $this->em->persist(Feeding::bottle($baby, new \DateTimeImmutable('2026-12-03 05:20:00'), 60, Feeding::MILK_FORMULA, $user));
        $this->em->flush();

        $tester = $this->import($this->export(), ['--baby' => (string) $baby->getId()]);

        self::assertStringContainsString('0 overlapping', $this->display($tester));
        self::assertCount(3, $this->feedingsOf($baby));
    }

    public function testItCanCreateTheExportsBaby(): void
    {
        $user = $this->createUser();

        $tester = $this->import($this->export(), ['--baby' => 'new']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        $baby = $this->em->getRepository(Baby::class)->findOneBy(['name' => 'Tom']);
        // The calendar date of midnight +01:00, not the UTC instant a day earlier.
        self::assertSame('2026-12-01', $baby->getBirthDate()->format('Y-m-d'));
        self::assertSame('male', $baby->getSex());
        self::assertSame(3070, $baby->getBirthWeight());
        self::assertSame([$user->getId()], array_map(static fn (User $u): ?int => $u->getId(), $baby->getCaregivers()));
        self::assertCount(2, $this->feedingsOf($baby));
    }

    public function testADryRunWritesNothing(): void
    {
        $baby = $this->createBaby($this->createUser());

        $tester = $this->import($this->export(), ['--baby' => (string) $baby->getId(), '--dry-run' => true]);

        self::assertStringContainsString('Would import 2 feedings and 2 weights', $this->display($tester));
        self::assertCount(0, $this->feedingsOf($baby));
        self::assertSame(0, $this->em->getRepository(WeightEntry::class)->count([]));
    }

    public function testSomeoneElsesBabyCannotBeChosen(): void
    {
        $this->createUser();
        $other = $this->createBaby($this->createUser('other@example.com'), 'Other');

        $tester = $this->import($this->export(), ['--baby' => (string) $other->getId()]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertCount(0, $this->feedingsOf($other));
    }

    public function testAnUnknownAddressFails(): void
    {
        $tester = $this->import($this->export(), ['--baby' => 'new'], 'nobody@example.com');

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('No user found', $tester->getDisplay());
    }

    public function testAFileThatIsNoBabyplusExportIsRefused(): void
    {
        $this->createUser();

        $tester = $this->import(['something' => 'else'], ['--baby' => 'new']);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertSame(0, $this->em->getRepository(Baby::class)->count([]));
    }

    public function testWithoutAPromptTheBabyMustBeGiven(): void
    {
        $this->createBaby($this->createUser(), 'Tom');

        $tester = $this->import($this->export(), [], interactive: false);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('--baby', $tester->getDisplay());
        self::assertStringContainsString('Tom', $tester->getDisplay());
    }

    public function testInteractivelyTheBabyIsChosenFromAList(): void
    {
        $baby = $this->createBaby($this->createUser(), 'Tom');

        $tester = $this->import($this->export(), [], inputs: [(string) $baby->getId()]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $this->display($tester));
        self::assertCount(2, $this->feedingsOf($baby));
    }

    /** @return array<string, mixed> */
    private function export(): array
    {
        return [
            'active_child' => ['babyid' => 1],
            'babyprofile' => [[
                'pid' => 1,
                'name' => 'Tom',
                'birthdate' => '2026-12-01T00:00:00.000+01:00',
                'gender' => 'boy',
                'birthweight' => 3.07,
            ]],
            'baby_nursingfeed' => [
                $this->feed(2, '2026-12-03T08:00:00.000+01:00', 0, 480, 'right', 'right'),
                $this->feed(1, '2026-12-03T06:17:50.892+01:00', 600, 300, 'both', 'left'),
            ],
            'baby_growth' => [
                ['babyid' => 1, 'pk' => 11, 'date' => '2026-12-01T00:00:00.000+01:00', 'weight' => 3.07, 'head' => 35.0, 'height' => 51.0],
                ['babyid' => 1, 'pk' => 12, 'date' => '2026-12-03T00:00:00.000+01:00', 'weight' => 2.94, 'head' => null, 'height' => null],
                ['babyid' => 1, 'pk' => 13, 'date' => '2026-12-04T00:00:00.000+01:00', 'weight' => null, 'head' => 36.0, 'height' => null],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function feed(int $pk, string $start, int $left, int $right, string $side, string $startingBreast): array
    {
        return [
            'babyid' => 1,
            'pk' => $pk,
            'startDate' => $start,
            'endDate' => $start,
            'leftDuration' => $left,
            'rightDuration' => $right,
            'nursingSide' => $side,
            'startingBreast' => $startingBreast,
            'note' => null,
        ];
    }

    /** The output with the console's line wrapping undone. */
    private function display(CommandTester $tester): string
    {
        return (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
    }

    /** @return list<Feeding> oldest first */
    private function feedingsOf(Baby $baby): array
    {
        $this->em->clear();

        return $this->em->getRepository(Feeding::class)->findBy(['baby' => $baby->getId()], ['startedAt' => 'ASC']);
    }

    /**
     * @param array<string, mixed> $export
     * @param array<string, mixed> $options
     * @param list<string> $inputs
     */
    private function import(array $export, array $options, string $email = 'user@example.com', bool $interactive = true, array $inputs = []): CommandTester
    {
        file_put_contents($this->file, json_encode($export, JSON_THROW_ON_ERROR));
        $command = (new Application(static::$kernel))->find('app:import:babyplus');

        $tester = new CommandTester($command);
        $tester->setInputs($inputs);
        $tester->execute(['file' => $this->file, 'email' => $email] + $options, ['interactive' => $interactive]);

        return $tester;
    }
}
