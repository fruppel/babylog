<?php

declare(strict_types=1);

namespace App\Controller;

use App\Api\Input;
use App\Api\InvalidInput;
use App\Api\Payload;
use App\Entity\Feeding;
use App\Entity\User;
use App\Repository\FeedingRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Meals. The breastfeeding timer: start on a side, tap to switch or pause, stop, or reset (which
 * deletes it); plus entering one by hand, correcting and deleting finished ones.
 *
 * One timer per baby at a time. Starting another while one runs answers 409 with the running one,
 * which is what happens when the other parent's phone started it a minute ago.
 */
final class FeedingController extends ApiController
{
    /** Twelve hours: longer than any feeding, short enough to catch minutes typed as seconds. */
    private const MAX_SIDE_SECONDS = 12 * 3600;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly FeedingRepository $feedings,
    ) {
    }

    /**
     * Finished feedings, optionally of one type: the latest 200, newest first — or, given `from` and
     * `to`, every one overlapping that range, oldest first. The range is capped at 35 days, which
     * covers any week the browser asks for across a daylight-saving change.
     */
    #[Route('/api/babies/{id}/feedings', name: 'feedings_list', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function list(#[CurrentUser] User $user, int $id, Request $request): JsonResponse
    {
        $baby = $this->babyOf($user, $id);
        $type = $request->query->get('type');
        if ($type !== null && !in_array($type, Feeding::TYPES, true)) {
            throw new InvalidInput('Unbekannte Art der Mahlzeit.');
        }
        $now = $this->now();

        if ($request->query->has('from') || $request->query->has('to')) {
            $range = Input::ofArray(['from' => $request->query->getString('from'), 'to' => $request->query->getString('to')]);
            $from = $range->instant('from', 'Der Beginn');
            $to = $range->instant('to', 'Das Ende');
            if ($to <= $from) {
                throw new InvalidInput('Das Ende muss nach dem Beginn liegen.');
            }
            if ($to > $from->modify('+35 days')) {
                throw new InvalidInput('Der Zeitraum darf höchstens 35 Tage lang sein.');
            }
            $feedings = $this->feedings->between($baby, $type, $from, $to);
        } else {
            $feedings = $this->feedings->latestOf($baby, $type, 200);
        }

        return $this->json([
            'feedings' => array_map(static fn (Feeding $f) => Payload::feeding($f, $now), $feedings),
        ]);
    }

    /** The running feeding, or null. */
    #[Route('/api/babies/{id}/feedings/current', name: 'feedings_current', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function current(#[CurrentUser] User $user, int $id): JsonResponse
    {
        $running = $this->feedings->runningOf($this->babyOf($user, $id));

        return $this->json(['feeding' => $running === null ? null : Payload::feeding($running, $this->now())]);
    }

    #[Route('/api/babies/{id}/feedings/start', name: 'feedings_start', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function start(#[CurrentUser] User $user, int $id, Request $request): JsonResponse
    {
        $baby = $this->babyOf($user, $id);
        $side = Input::of($request)->oneOf('side', 'Die Seite', Feeding::SIDES);
        $now = $this->now();

        $running = $this->feedings->runningOf($baby);
        if ($running !== null) {
            return $this->json([
                'error' => 'Es läuft bereits eine Mahlzeit.',
                'feeding' => Payload::feeding($running, $now),
            ], Response::HTTP_CONFLICT);
        }

        $feeding = Feeding::startBreast($baby, $side, $now, $user);
        $this->em->persist($feeding);
        $this->em->flush();

        return $this->json(Payload::feeding($feeding, $now), Response::HTTP_CREATED);
    }

    /** Tapping L or R on a running feeding: switch to it, or pause it when it is the active one. */
    #[Route('/api/feedings/{id}/side', name: 'feedings_side', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function side(#[CurrentUser] User $user, int $id, Request $request): JsonResponse
    {
        $feeding = $this->feeding($user, $id);
        $side = Input::of($request)->oneOf('side', 'Die Seite', Feeding::SIDES);
        $now = $this->now();

        return $this->apply($feeding, $now, static fn () => $feeding->tap($side, $now));
    }

    #[Route('/api/feedings/{id}/stop', name: 'feedings_stop', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function stop(#[CurrentUser] User $user, int $id, Request $request): JsonResponse
    {
        $feeding = $this->feeding($user, $id);
        $input = Input::of($request);
        $now = $this->now();

        return $this->apply($feeding, $now, static function () use ($feeding, $input, $now) {
            if ($input->has('note')) {
                $feeding->setNote($input->optionalString('note', 'Die Notiz'));
            }
            $feeding->stop($now);
        });
    }

    /** "Manuell hinzufügen": a finished breastfeeding, with its start and the minutes per side. */
    #[Route('/api/babies/{id}/feedings', name: 'feedings_create', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function create(#[CurrentUser] User $user, int $id, Request $request): JsonResponse
    {
        $baby = $this->babyOf($user, $id);
        $input = Input::of($request);
        $now = $this->now();

        $input->oneOf('type', 'Die Art', Feeding::TYPES);
        [$left, $right] = $this->durations($input);
        $feeding = Feeding::manualBreast(
            $baby,
            $input->dateTime('startedAt', 'Der Beginn', $now),
            $left,
            $right,
            $this->lastSide($input),
            $user,
        );
        $feeding->setNote($input->optionalString('note', 'Die Notiz'));

        $this->em->persist($feeding);
        $this->em->flush();

        return $this->json(Payload::feeding($feeding, $now), Response::HTTP_CREATED);
    }

    /**
     * Corrects a feeding. Running: only its start ("Bearbeiten" on "Um 20:11 angefangen") and the
     * note. Finished: start, the seconds per side and the note.
     */
    #[Route('/api/feedings/{id}', name: 'feedings_update', methods: ['PATCH'], requirements: ['id' => '\d+'])]
    public function update(#[CurrentUser] User $user, int $id, Request $request): JsonResponse
    {
        $feeding = $this->feeding($user, $id);
        $input = Input::of($request);
        $now = $this->now();

        return $this->apply($feeding, $now, function () use ($feeding, $input, $now) {
            if ($input->has('note')) {
                $feeding->setNote($input->optionalString('note', 'Die Notiz'));
            }

            if ($feeding->isRunning()) {
                if ($input->has('leftSeconds') || $input->has('rightSeconds')) {
                    throw new InvalidInput('Die Dauer einer laufenden Mahlzeit ergibt sich aus dem Timer.');
                }
                if ($input->has('startedAt')) {
                    $feeding->moveStart($input->dateTime('startedAt', 'Der Beginn', $now), $now);
                }

                return;
            }

            if ($input->has('startedAt') || $input->has('leftSeconds') || $input->has('rightSeconds') || $input->has('lastSide')) {
                $left = $input->has('leftSeconds') ? $this->seconds($input, 'leftSeconds', 'Die Dauer links') : $feeding->secondsOn(Feeding::LEFT, $now);
                $right = $input->has('rightSeconds') ? $this->seconds($input, 'rightSeconds', 'Die Dauer rechts') : $feeding->secondsOn(Feeding::RIGHT, $now);
                $feeding->correct(
                    $input->has('startedAt') ? $input->dateTime('startedAt', 'Der Beginn', $now) : $feeding->getStartedAt(),
                    $left,
                    $right,
                    $input->has('lastSide') ? $this->lastSide($input) : $feeding->getLastSide(),
                );
            }
        });
    }

    /** Deletes a finished feeding, or resets ("Zurücksetzen") a running one. */
    #[Route('/api/feedings/{id}', name: 'feedings_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(#[CurrentUser] User $user, int $id): JsonResponse
    {
        $this->em->remove($this->feeding($user, $id));
        $this->em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    private function feeding(User $user, int $id): Feeding
    {
        return $this->entryOf($user, $this->feedings->find($id), 'Mahlzeit');
    }

    /** Runs a change, turning the entity's refusals into 409/422, and answers with the result. */
    private function apply(Feeding $feeding, \DateTimeImmutable $now, callable $change): JsonResponse
    {
        try {
            $change();
        } catch (\DomainException $e) {
            return $this->json(['error' => $e->getMessage(), 'feeding' => Payload::feeding($feeding, $now)], Response::HTTP_CONFLICT);
        }
        $this->em->flush();

        return $this->json(Payload::feeding($feeding, $now));
    }

    /** @return array{int, int} */
    private function durations(Input $input): array
    {
        $left = $input->has('leftSeconds') ? $this->seconds($input, 'leftSeconds', 'Die Dauer links') : 0;
        $right = $input->has('rightSeconds') ? $this->seconds($input, 'rightSeconds', 'Die Dauer rechts') : 0;
        if ($left + $right === 0) {
            throw new InvalidInput('Bitte eine Dauer für mindestens eine Seite angeben.');
        }

        return [$left, $right];
    }

    private function seconds(Input $input, string $key, string $label): int
    {
        return $input->int($key, $label, 0, self::MAX_SIDE_SECONDS);
    }

    private function lastSide(Input $input): ?string
    {
        return $input->optionalString('lastSide', 'Die letzte Seite') === null ? null : $input->oneOf('lastSide', 'Die letzte Seite', Feeding::SIDES);
    }
}
