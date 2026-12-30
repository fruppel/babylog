<?php

declare(strict_types=1);

namespace App\Controller;

use App\Api\Input;
use App\Api\InvalidInput;
use App\Api\Payload;
use App\Entity\Baby;
use App\Entity\DiaperChange;
use App\Entity\Feeding;
use App\Entity\User;
use App\Repository\DiaperChangeRepository;
use App\Repository\FeedingRepository;
use App\Repository\UserRepository;
use App\Repository\VitaminDDoseRepository;
use App\Repository\WeightEntryRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Babies, who looks after them, and the overview the home screen opens on. */
final class BabyController extends ApiController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $users,
        private readonly FeedingRepository $feedings,
        private readonly DiaperChangeRepository $diapers,
        private readonly WeightEntryRepository $weights,
        private readonly VitaminDDoseRepository $vitaminD,
    ) {
    }

    #[Route('/api/babies', name: 'babies_list', methods: ['GET'])]
    public function list(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json(['babies' => array_map(Payload::baby(...), $this->babies->caredForBy($user))]);
    }

    #[Route('/api/babies', name: 'babies_create', methods: ['POST'])]
    public function create(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $input = Input::of($request);
        $baby = new Baby($input->string('name', 'Der Name', 100), $this->birthDate($input), $user);
        $baby->setSex($this->sex($input));
        $baby->setBirthWeight($this->birthWeight($input));
        $baby->setVitaminDFrom($this->vitaminDFrom($input));
        if ($input->has('pumpingSetsNextSide')) {
            $baby->setPumpingSetsNextSide($this->pumpingSetsNextSide($input));
        }

        $this->em->persist($baby);
        $this->em->flush();

        return $this->json(Payload::baby($baby), Response::HTTP_CREATED);
    }

    #[Route('/api/babies/{id}', name: 'babies_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(#[CurrentUser] User $user, int $id): JsonResponse
    {
        return $this->json(Payload::baby($this->babyOf($user, $id)));
    }

    #[Route('/api/babies/{id}', name: 'babies_update', methods: ['PATCH'], requirements: ['id' => '\d+'])]
    public function update(#[CurrentUser] User $user, int $id, Request $request): JsonResponse
    {
        $baby = $this->babyOf($user, $id);
        $input = Input::of($request);

        if ($input->has('name')) {
            $baby->setName($input->string('name', 'Der Name', 100));
        }
        if ($input->has('birthDate')) {
            $baby->setBirthDate($this->birthDate($input));
        }
        if ($input->has('sex')) {
            $baby->setSex($this->sex($input));
        }
        if ($input->has('birthWeight')) {
            $baby->setBirthWeight($this->birthWeight($input));
        }
        if ($input->has('vitaminDFrom')) {
            $baby->setVitaminDFrom($this->vitaminDFrom($input));
        }
        if ($input->has('pumpingSetsNextSide')) {
            $baby->setPumpingSetsNextSide($this->pumpingSetsNextSide($input));
        }
        $this->em->flush();

        return $this->json(Payload::baby($baby));
    }

    /** Deletes the baby with everything logged for it, for every caregiver. */
    #[Route('/api/babies/{id}', name: 'babies_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(#[CurrentUser] User $user, int $id): JsonResponse
    {
        $this->em->remove($this->babyOf($user, $id));
        $this->em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * Adds another account as caregiver, by its e-mail address. The account has to exist: there is
     * no mail to invite someone with, so they register first.
     */
    #[Route('/api/babies/{id}/caregivers', name: 'babies_caregivers_add', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function addCaregiver(#[CurrentUser] User $user, int $id, Request $request): JsonResponse
    {
        $baby = $this->babyOf($user, $id);
        $email = Input::of($request)->string('email', 'Die E-Mail-Adresse', 180);

        $other = $this->users->findByEmail($email)
            ?? throw new NotFoundHttpException('Zu dieser E-Mail-Adresse gibt es kein Konto. Die Person muss sich zuerst registrieren.');
        $baby->addCaregiver($other);
        $this->em->flush();

        return $this->json(Payload::baby($baby));
    }

    /** Removing yourself is leaving. The last caregiver cannot leave: that is what deleting is for. */
    #[Route('/api/babies/{id}/caregivers/{userId}', name: 'babies_caregivers_remove', methods: ['DELETE'], requirements: ['id' => '\d+', 'userId' => '\d+'])]
    public function removeCaregiver(#[CurrentUser] User $user, int $id, int $userId): JsonResponse
    {
        $baby = $this->babyOf($user, $id);
        $other = null;
        foreach ($baby->getCaregivers() as $caregiver) {
            if ($caregiver->getId() === $userId) {
                $other = $caregiver;
            }
        }
        if ($other === null) {
            throw new NotFoundHttpException('Diese Person kümmert sich nicht um dieses Baby.');
        }
        if (count($baby->getCaregivers()) === 1) {
            return $this->json(['error' => 'Die letzte Bezugsperson kann nicht entfernt werden. Lösche das Baby stattdessen.'], Response::HTTP_CONFLICT);
        }

        $baby->removeCaregiver($other);
        $this->em->flush();

        return $this->json(Payload::baby($baby));
    }

    /**
     * The home screen: a running feeding, the last of each kind of entry, which side is next, and
     * counts since `since` — the browser's local midnight, since only it knows the time zone the
     * day starts in. Without it, the last 24 hours.
     */
    #[Route('/api/babies/{id}/summary', name: 'babies_summary', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function summary(#[CurrentUser] User $user, int $id, Request $request): JsonResponse
    {
        $baby = $this->babyOf($user, $id);
        $now = $this->now();
        $since = $request->query->has('since')
            ? Input::ofArray(['since' => $request->query->getString('since')])->dateTime('since', 'Der Beginn', $now)
            : $now->modify('-24 hours');

        $running = $this->feedings->runningOf($baby);
        $lastFeeding = $this->feedings->lastMealOf($baby);
        $lastDiaper = $this->diapers->lastOf($baby);
        $lastWeight = $this->weights->lastOf($baby);
        $entries = $this->feedings->since($baby, $since);
        $feedings = array_filter($entries, static fn (Feeding $f) => $f->isMeal());
        $pumped = array_filter($entries, static fn (Feeding $f) => $f->getType() === Feeding::TYPE_PUMPING);
        $diapers = $this->diapers->since($baby, $since);
        $vitaminD = $this->vitaminD->givenSince($baby, $since);

        return $this->json([
            'baby' => Payload::baby($baby),
            'runningFeeding' => $running === null ? null : Payload::feeding($running, $now),
            'lastFeeding' => $lastFeeding === null ? null : Payload::feeding($lastFeeding, $now),
            'nextSide' => $this->feedings->nextSideOf($baby),
            'lastDiaper' => $lastDiaper === null ? null : Payload::diaper($lastDiaper),
            'lastWeight' => $lastWeight === null ? null : Payload::weight($lastWeight),
            'since' => Payload::time($since),
            'vitaminD' => $vitaminD === null ? null : Payload::vitaminD($vitaminD),
            'feedings' => [
                'count' => count($feedings),
                'totalSeconds' => array_sum(array_map(static fn (Feeding $f) => $f->totalSeconds($now), $feedings)),
                'bottleMl' => array_sum(array_map(static fn (Feeding $f) => $f->getAmountMl() ?? 0, $feedings)),
            ],
            'pumpedMl' => array_sum(array_map(static fn (Feeding $f) => $f->getAmountMl() ?? 0, $pumped)),
            'diapers' => [
                'count' => count($diapers),
                'wet' => count(array_filter($diapers, static fn (DiaperChange $d) => $d->isWet())),
                'dirty' => count(array_filter($diapers, static fn (DiaperChange $d) => $d->isDirty())),
            ],
        ]);
    }

    private function birthDate(Input $input): \DateTimeImmutable
    {
        $date = $input->date('birthDate', 'Das Geburtsdatum');
        // A day's grace: the date is the parents' local one, and their today can be UTC's tomorrow.
        if ($date > $this->now()->modify('+1 day')) {
            throw new InvalidInput('Das Geburtsdatum liegt in der Zukunft.');
        }

        return $date;
    }

    /** Optional; the same bounds as a weighing, where a value outside them is kg typed as g. */
    private function birthWeight(Input $input): ?int
    {
        return $input->isEmpty('birthWeight') ? null : $input->int('birthWeight', 'Das Geburtsgewicht', WeightController::MIN_GRAMS, WeightController::MAX_GRAMS);
    }

    /** Optional: no date, no daily question. */
    private function vitaminDFrom(Input $input): ?\DateTimeImmutable
    {
        return $input->isEmpty('vitaminDFrom') ? null : $input->date('vitaminDFrom', 'Vitamin D ab');
    }

    private function pumpingSetsNextSide(Input $input): bool
    {
        return $input->bool('pumpingSetsNextSide', 'Abpumpen für die nächste Seite');
    }

    /** Optional: absent, null or empty means unknown. */
    private function sex(Input $input): ?string
    {
        return $input->optionalString('sex', 'Das Geschlecht') === null ? null : $input->oneOf('sex', 'Das Geschlecht', Baby::SEXES);
    }
}
