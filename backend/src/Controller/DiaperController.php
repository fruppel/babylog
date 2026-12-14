<?php

declare(strict_types=1);

namespace App\Controller;

use App\Api\Input;
use App\Api\Payload;
use App\Entity\DiaperChange;
use App\Entity\User;
use App\Repository\DiaperChangeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Diaper changes: one tap logs one, now; the time can be corrected afterwards. */
final class DiaperController extends ApiController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DiaperChangeRepository $diapers,
    ) {
    }

    #[Route('/api/babies/{id}/diapers', name: 'diapers_list', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function list(#[CurrentUser] User $user, int $id): JsonResponse
    {
        $baby = $this->babyOf($user, $id);

        return $this->json(['diapers' => array_map(Payload::diaper(...), $this->diapers->latestOf($baby, 200))]);
    }

    #[Route('/api/babies/{id}/diapers', name: 'diapers_create', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function create(#[CurrentUser] User $user, int $id, Request $request): JsonResponse
    {
        $baby = $this->babyOf($user, $id);
        $input = Input::of($request);

        $change = new DiaperChange(
            $baby,
            $input->has('changedAt') ? $input->dateTime('changedAt', 'Der Zeitpunkt', $this->now()) : $this->now(),
            $input->bool('wet', 'Nass'),
            $input->bool('dirty', 'Voll'),
            $user,
        );
        $change->setNote($input->optionalString('note', 'Die Notiz'));

        $this->em->persist($change);
        $this->em->flush();

        return $this->json(Payload::diaper($change), Response::HTTP_CREATED);
    }

    #[Route('/api/diapers/{id}', name: 'diapers_update', methods: ['PATCH'], requirements: ['id' => '\d+'])]
    public function update(#[CurrentUser] User $user, int $id, Request $request): JsonResponse
    {
        $change = $this->entryOf($user, $this->diapers->find($id), 'Eintrag');
        $input = Input::of($request);

        if ($input->has('changedAt')) {
            $change->setChangedAt($input->dateTime('changedAt', 'Der Zeitpunkt', $this->now()));
        }
        if ($input->has('wet')) {
            $change->setWet($input->bool('wet', 'Nass'));
        }
        if ($input->has('dirty')) {
            $change->setDirty($input->bool('dirty', 'Voll'));
        }
        if ($input->has('note')) {
            $change->setNote($input->optionalString('note', 'Die Notiz'));
        }
        $this->em->flush();

        return $this->json(Payload::diaper($change));
    }

    #[Route('/api/diapers/{id}', name: 'diapers_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(#[CurrentUser] User $user, int $id): JsonResponse
    {
        $this->em->remove($this->entryOf($user, $this->diapers->find($id), 'Eintrag'));
        $this->em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}
