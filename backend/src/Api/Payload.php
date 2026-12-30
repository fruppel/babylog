<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\Baby;
use App\Entity\DiaperChange;
use App\Entity\Feeding;
use App\Entity\User;
use App\Entity\VitaminDDose;
use App\Entity\WeightEntry;

/**
 * How entities are written out to the API.
 *
 * One place rather than a serializer configuration, so the entity never learns what the frontend
 * looks like, and a field reaches the response by decision rather than by default — the password
 * hash and the API token are on the same row as the e-mail address.
 */
final class Payload
{
    /** @return array{id: ?int, email: string, roles: list<string>} */
    public static function user(User $user): array
    {
        return [
            'id' => $user->getId(),
            'email' => $user->getEmail(),
            'roles' => $user->getRoles(),
        ];
    }

    /** @return array<string, mixed> */
    public static function baby(Baby $baby): array
    {
        return [
            'id' => $baby->getId(),
            'name' => $baby->getName(),
            'birthDate' => $baby->getBirthDate()->format('Y-m-d'),
            'sex' => $baby->getSex(),
            'birthWeight' => $baby->getBirthWeight(),
            'vitaminDFrom' => $baby->getVitaminDFrom()?->format('Y-m-d'),
            'pumpingSetsNextSide' => $baby->doesPumpingSetNextSide(),
            'caregivers' => array_map(
                static fn (User $user) => ['id' => $user->getId(), 'email' => $user->getEmail()],
                $baby->getCaregivers(),
            ),
        ];
    }

    /** @return array<string, mixed> */
    public static function weight(WeightEntry $entry): array
    {
        return [
            'id' => $entry->getId(),
            'measuredAt' => self::time($entry->getMeasuredAt()),
            'grams' => $entry->getGrams(),
            'note' => $entry->getNote(),
            'createdBy' => $entry->getCreatedBy()?->getEmail(),
        ];
    }

    /** @return array<string, mixed> */
    public static function diaper(DiaperChange $change): array
    {
        return [
            'id' => $change->getId(),
            'changedAt' => self::time($change->getChangedAt()),
            'wet' => $change->isWet(),
            'dirty' => $change->isDirty(),
            'note' => $change->getNote(),
            'createdBy' => $change->getCreatedBy()?->getEmail(),
        ];
    }

    /**
     * Seconds as of $now, the server's clock. A running timer is shown by counting on from these in
     * the browser, from when the response arrived: that way the phone's clock being a minute off
     * changes nothing.
     *
     * @return array<string, mixed>
     */
    public static function feeding(Feeding $feeding, \DateTimeImmutable $now): array
    {
        return [
            'id' => $feeding->getId(),
            'type' => $feeding->getType(),
            'startedAt' => self::time($feeding->getStartedAt()),
            'endedAt' => $feeding->getEndedAt() === null ? null : self::time($feeding->getEndedAt()),
            'running' => $feeding->isRunning(),
            'leftSeconds' => $feeding->secondsOn(Feeding::LEFT, $now),
            'rightSeconds' => $feeding->secondsOn(Feeding::RIGHT, $now),
            'totalSeconds' => $feeding->totalSeconds($now),
            'activeSide' => $feeding->getActiveSide(),
            'lastSide' => $feeding->getLastSide(),
            'sides' => $feeding->sidesUsed($now),
            'amountMl' => $feeding->getAmountMl(),
            'milk' => $feeding->getMilk(),
            'note' => $feeding->getNote(),
            'createdBy' => $feeding->getCreatedBy()?->getEmail(),
        ];
    }

    /** @return array<string, mixed> */
    public static function vitaminD(VitaminDDose $dose): array
    {
        return [
            'id' => $dose->getId(),
            'givenAt' => self::time($dose->getGivenAt()),
            'createdBy' => $dose->getCreatedBy()?->getEmail(),
        ];
    }

    public static function time(\DateTimeImmutable $time): string
    {
        return $time->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM);
    }
}
