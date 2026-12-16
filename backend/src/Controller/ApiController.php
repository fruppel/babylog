<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Baby;
use App\Entity\User;
use App\Repository\BabyRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * What every controller about a baby needs: finding one of the signed-in user's babies.
 *
 * Someone else's baby is a 404, not a 403 — a 403 would confirm that the id exists.
 */
abstract class ApiController extends AbstractController
{
    protected BabyRepository $babies;

    #[Required]
    public function setBabyRepository(BabyRepository $babies): void
    {
        $this->babies = $babies;
    }

    protected function babyOf(User $user, int $id): Baby
    {
        return $this->babies->findOf($user, $id) ?? throw new NotFoundHttpException('Baby nicht gefunden.');
    }

    /**
     * @template T of object
     *
     * @param T|null $entry an entry found by id; it counts as found only if its baby is the user's
     *
     * @return T
     */
    protected function entryOf(User $user, ?object $entry, string $what): object
    {
        if ($entry === null || !method_exists($entry, 'getBaby') || !$entry->getBaby()->isCaredForBy($user)) {
            throw new NotFoundHttpException(sprintf('%s nicht gefunden.', $what));
        }

        return $entry;
    }

    protected function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
