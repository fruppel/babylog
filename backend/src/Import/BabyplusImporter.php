<?php

declare(strict_types=1);

namespace App\Import;

use App\Entity\Baby;
use App\Entity\Feeding;
use App\Entity\ImportedRecord;
use App\Entity\User;
use App\Entity\WeightEntry;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Reads a "Baby+" data export (JSON) into Babylog: breastfeedings (`baby_nursingfeed`) and weights
 * (`baby_growth`). Everything else in the export has no counterpart here yet and is left alone.
 *
 * Idempotent per baby: each entry's `pk` is recorded in ImportedRecord and skipped next time. A
 * feeding that overlaps a breastfeeding already in Babylog is skipped too — that is the same feeding, logged in
 * both apps while switching over.
 */
final class BabyplusImporter
{
    public const SOURCE = 'babyplus';

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * @return array<string, mixed> the export, checked to be one this importer understands
     */
    public static function parse(string $json): array
    {
        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException('The file is not valid JSON: ' . $e->getMessage());
        }
        if (!is_array($data) || !isset($data['babyprofile'], $data['baby_nursingfeed'], $data['baby_growth'])) {
            throw new \InvalidArgumentException('This does not look like a Baby+ export: babyprofile, baby_nursingfeed or baby_growth is missing.');
        }

        return $data;
    }

    /**
     * The export's baby (the active child when it holds several), as name, birth date and sex for
     * creating it in Babylog.
     *
     * @param array<string, mixed> $data
     * @return array{id: int, name: string, birthDate: \DateTimeImmutable, sex: ?string, birthWeight: ?int}
     */
    public static function profile(array $data): array
    {
        $activeId = $data['active_child']['babyid'] ?? null;
        $profiles = $data['babyprofile'];
        $profile = current(array_filter($profiles, static fn (array $p): bool => $p['pid'] === $activeId)) ?: ($profiles[0] ?? null);
        if ($profile === null) {
            throw new \InvalidArgumentException('The export contains no baby.');
        }

        return [
            'id' => (int) $profile['pid'],
            'name' => (string) $profile['name'],
            // The calendar date as the app showed it, not the UTC instant: midnight +01:00 is the
            // day before in UTC.
            'birthDate' => new \DateTimeImmutable(substr((string) $profile['birthdate'], 0, 10)),
            'sex' => match ($profile['gender'] ?? null) {
                'boy' => 'male',
                'girl' => 'female',
                default => null,
            },
            'birthWeight' => is_numeric($profile['birthweight'] ?? null) && $profile['birthweight'] > 0 ? (int) round($profile['birthweight'] * 1000) : null,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function import(array $data, Baby $baby, User $importedBy, bool $dryRun = false): ImportResult
    {
        $result = new ImportResult();
        $exportBabyId = self::profile($data)['id'];
        $known = $this->knownIds($baby);

        $feeds = array_filter($data['baby_nursingfeed'], static fn (array $f): bool => $f['babyid'] === $exportBabyId);
        usort($feeds, static fn (array $a, array $b): int => strcmp($a['startDate'], $b['startDate']));

        foreach ($feeds as $feed) {
            $key = 'feeding:' . $feed['pk'];
            if (isset($known[$key])) {
                ++$result->alreadyImported;
                continue;
            }
            $startedAt = self::utc($feed['startDate']);
            $left = (int) $feed['leftDuration'];
            $right = (int) $feed['rightDuration'];
            $endedAt = $startedAt->modify(sprintf('+%d seconds', $left + $right));
            if ($this->overlapsAFeeding($baby, $startedAt, $endedAt)) {
                ++$result->overlapping;
                $this->remember($baby, $key, $dryRun);
                continue;
            }

            if (!$dryRun) {
                $this->em->persist(Feeding::manualBreast($baby, $startedAt, $left, $right, self::lastSide($feed), $importedBy));
            }
            $this->remember($baby, $key, $dryRun);
            ++$result->feedings;
        }

        foreach ($data['baby_growth'] as $growth) {
            if ($growth['babyid'] !== $exportBabyId || $growth['weight'] === null) {
                continue;
            }
            $key = 'weight:' . $growth['pk'];
            if (isset($known[$key])) {
                ++$result->alreadyImported;
                continue;
            }
            if (!$dryRun) {
                $this->em->persist(new WeightEntry($baby, self::utc($growth['date']), (int) round($growth['weight'] * 1000), $importedBy));
            }
            $this->remember($baby, $key, $dryRun);
            ++$result->weights;
        }

        if (!$dryRun) {
            $this->em->flush();
        }

        return $result;
    }

    /** @return array<string, true> */
    private function knownIds(Baby $baby): array
    {
        // A baby a dry run would create has no row yet, and so nothing imported.
        if ($baby->getId() === null) {
            return [];
        }
        $ids = $this->em->createQueryBuilder()
            ->select('r.externalId')
            ->from(ImportedRecord::class, 'r')
            ->where('r.baby = :baby')
            ->andWhere('r.source = :source')
            ->setParameter('baby', $baby)
            ->setParameter('source', self::SOURCE)
            ->getQuery()
            ->getSingleColumnResult();

        return array_fill_keys($ids, true);
    }

    private function remember(Baby $baby, string $key, bool $dryRun): void
    {
        if (!$dryRun) {
            $this->em->persist(new ImportedRecord($baby, self::SOURCE, $key));
        }
    }

    private function overlapsAFeeding(Baby $baby, \DateTimeImmutable $startedAt, \DateTimeImmutable $endedAt): bool
    {
        if ($baby->getId() === null) {
            return false;
        }
        $count = $this->em->createQueryBuilder()
            ->select('COUNT(f.id)')
            ->from(Feeding::class, 'f')
            ->where('f.baby = :baby')
            ->andWhere('f.type = :type')
            ->andWhere('f.startedAt < :end')
            ->andWhere('f.endedAt IS NULL OR f.endedAt > :start')
            ->setParameter('baby', $baby)
            ->setParameter('type', Feeding::TYPE_BREAST)
            ->setParameter('start', $startedAt)
            ->setParameter('end', $endedAt)
            ->getQuery()
            ->getSingleScalarResult();

        return $count > 0;
    }

    /**
     * Baby+ records the side it started on, and "both" when both were used. Babylog wants the side
     * it ended on, which drives the suggestion for the next feeding: after both, that is the one it
     * did not start on.
     *
     * @param array<string, mixed> $feed
     */
    private static function lastSide(array $feed): ?string
    {
        $start = match ($feed['startingBreast'] ?? null) {
            'left' => Feeding::LEFT,
            'right' => Feeding::RIGHT,
            default => null,
        };

        return match ($feed['nursingSide'] ?? null) {
            'left' => Feeding::LEFT,
            'right' => Feeding::RIGHT,
            'both' => match ($start) {
                Feeding::LEFT => Feeding::RIGHT,
                Feeding::RIGHT => Feeding::LEFT,
                default => null,
            },
            default => null,
        };
    }

    /** Whole seconds in UTC, which is what every column here holds. */
    private static function utc(string $value): \DateTimeImmutable
    {
        $dateTime = (new \DateTimeImmutable($value))->setTimezone(new \DateTimeZone('UTC'));

        return $dateTime->setTime((int) $dateTime->format('H'), (int) $dateTime->format('i'), (int) $dateTime->format('s'));
    }
}
