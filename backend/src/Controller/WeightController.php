<?php

declare(strict_types=1);

namespace App\Controller;

use App\Api\Input;
use App\Api\Payload;
use App\Entity\User;
use App\Entity\WeightEntry;
use App\Repository\WeightEntryRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Weighings. Grams between 200 and 30 000: anything outside is a typo, most likely kg typed as g. */
final class WeightController extends ApiController
{
    private const MIN_GRAMS = 200;
    private const MAX_GRAMS = 30000;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly WeightEntryRepository $weights,
    ) {
    }

    #[Route('/api/babies/{id}/weights', name: 'weights_list', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function list(#[CurrentUser] User $user, int $id): JsonResponse
    {
        $baby = $this->babyOf($user, $id);

        return $this->json(['weights' => array_map(Payload::weight(...), $this->weights->latestOf($baby, 500))]);
    }

    #[Route('/api/babies/{id}/weights', name: 'weights_create', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function create(#[CurrentUser] User $user, int $id, Request $request): JsonResponse
    {
        $baby = $this->babyOf($user, $id);
        $input = Input::of($request);

        $entry = new WeightEntry(
            $baby,
            $input->has('measuredAt') ? $input->dateTime('measuredAt', 'Der Zeitpunkt', $this->now()) : $this->now(),
            $input->int('grams', 'Das Gewicht', self::MIN_GRAMS, self::MAX_GRAMS),
            $user,
        );
        $entry->setNote($input->optionalString('note', 'Die Notiz'));

        $this->em->persist($entry);
        $this->em->flush();

        return $this->json(Payload::weight($entry), Response::HTTP_CREATED);
    }

    #[Route('/api/weights/{id}', name: 'weights_update', methods: ['PATCH'], requirements: ['id' => '\d+'])]
    public function update(#[CurrentUser] User $user, int $id, Request $request): JsonResponse
    {
        $entry = $this->entryOf($user, $this->weights->find($id), 'Eintrag');
        $input = Input::of($request);

        if ($input->has('measuredAt')) {
            $entry->setMeasuredAt($input->dateTime('measuredAt', 'Der Zeitpunkt', $this->now()));
        }
        if ($input->has('grams')) {
            $entry->setGrams($input->int('grams', 'Das Gewicht', self::MIN_GRAMS, self::MAX_GRAMS));
        }
        if ($input->has('note')) {
            $entry->setNote($input->optionalString('note', 'Die Notiz'));
        }
        $this->em->flush();

        return $this->json(Payload::weight($entry));
    }

    #[Route('/api/weights/{id}', name: 'weights_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(#[CurrentUser] User $user, int $id): JsonResponse
    {
        $this->em->remove($this->entryOf($user, $this->weights->find($id), 'Eintrag'));
        $this->em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}
