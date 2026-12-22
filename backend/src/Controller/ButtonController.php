<?php

declare(strict_types=1);

namespace App\Controller;

use App\Api\Input;
use App\Api\Payload;
use App\Entity\DiaperChange;
use App\Repository\ButtonTokenRepository;
use App\Repository\DiaperChangeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Diaper changes from a hardware button, authenticated by a ButtonToken instead of a sign-in.
 *
 * Public to the firewall (security.yaml lets it through, RouteProtectionTest lists it): the token is
 * checked here, because it is not a user's token and must not open any other route. It is sent as
 * `Authorization: Button <token>` — not `Bearer`, which the firewall would try as an ApiToken and
 * refuse.
 */
final class ButtonController extends ApiController
{
    /**
     * A button sends its press more than once when the first answer is slow or lost. A change of the
     * same kind this recent is taken to be that press, not a new diaper.
     */
    private const REPEAT_WINDOW = '-60 seconds';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ButtonTokenRepository $tokens,
        private readonly DiaperChangeRepository $diapers,
    ) {
    }

    #[Route('/api/button/diapers', name: 'button_diapers_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $header = $request->headers->get('Authorization', '');
        $token = str_starts_with($header, 'Button ') ? $this->tokens->findByToken(substr($header, 7)) : null;

        if ($token === null || !$token->isValid()) {
            return new JsonResponse(['error' => 'Ungültiger Taster-Schlüssel.'], Response::HTTP_UNAUTHORIZED);
        }

        $input = Input::of($request);
        $wet = $input->bool('wet', 'Nass');
        $dirty = $input->bool('dirty', 'Voll');
        $now = $this->now();
        $baby = $token->getBaby();
        $token->markUsed($now);

        $repeated = $this->diapers->sameKindSince($baby, $wet, $dirty, $now->modify(self::REPEAT_WINDOW));
        if ($repeated !== null) {
            $this->em->flush();

            return $this->json(Payload::diaper($repeated), Response::HTTP_OK);
        }

        $change = new DiaperChange($baby, $now, $wet, $dirty, $token->getCreatedBy());
        $this->em->persist($change);
        $this->em->flush();

        return $this->json(Payload::diaper($change), Response::HTTP_CREATED);
    }
}
