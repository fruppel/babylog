<?php

declare(strict_types=1);

namespace App\Controller;

use App\Api\Input;
use App\Api\Payload;
use App\Entity\User;
use App\Entity\VitaminDDose;
use App\Repository\VitaminDDoseRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Ticking off the daily vitamin D, looking back at earlier days, correcting when it was given, and
 * undoing a tick made by mistake.
 */
final class VitaminDController extends ApiController
{
    public function __construct(
        private readonly VitaminDDoseRepository $doses,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/api/babies/{id}/vitamin-d', name: 'vitamin_d_list', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function list(#[CurrentUser] User $user, int $id): JsonResponse
    {
        $baby = $this->babyOf($user, $id);

        return $this->json(['doses' => array_map(Payload::vitaminD(...), $this->doses->latestOf($baby, 200))]);
    }

    /**
     * `since` is the browser's local midnight: "today" is the parents' day, not UTC's. If a dose was
     * already given since then — both parents tapping at once — the answer is 409 with that dose, so
     * nobody gives a second one.
     */
    #[Route('/api/babies/{id}/vitamin-d', name: 'vitamin_d_give', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function give(#[CurrentUser] User $user, int $id, Request $request): JsonResponse
    {
        $baby = $this->babyOf($user, $id);
        $now = $this->now();
        $since = Input::of($request)->dateTime('since', 'Der Beginn des Tages', $now);

        $given = $this->doses->givenSince($baby, $since);
        if ($given !== null) {
            return $this->json(['error' => 'Vitamin D wurde heute schon gegeben.', 'dose' => Payload::vitaminD($given)], Response::HTTP_CONFLICT);
        }

        $dose = new VitaminDDose($baby, $now, $user);
        $this->em->persist($dose);
        $this->em->flush();

        return $this->json(Payload::vitaminD($dose), Response::HTTP_CREATED);
    }

    /**
     * Corrects when a dose was given, for a tick made later than the dose. The browser offers only
     * the time and keeps the day, which only it knows, so a day never ends up with two doses.
     */
    #[Route('/api/vitamin-d/{id}', name: 'vitamin_d_update', methods: ['PATCH'], requirements: ['id' => '\d+'])]
    public function update(#[CurrentUser] User $user, int $id, Request $request): JsonResponse
    {
        $dose = $this->entryOf($user, $this->doses->find($id), 'Eintrag');
        $dose->setGivenAt(Input::of($request)->dateTime('givenAt', 'Die Uhrzeit', $this->now()));
        $this->em->flush();

        return $this->json(Payload::vitaminD($dose));
    }

    #[Route('/api/vitamin-d/{id}', name: 'vitamin_d_undo', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function undo(#[CurrentUser] User $user, int $id): JsonResponse
    {
        $this->em->remove($this->entryOf($user, $this->doses->find($id), 'Eintrag'));
        $this->em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}
