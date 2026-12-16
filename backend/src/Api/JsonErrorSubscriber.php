<?php

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;

/**
 * Every refusal under /api answers JSON with an `error` the frontend can show: 404 for a baby
 * that is not yours, 422 for input, 405 for a wrong method. Otherwise these would be the
 * framework's HTML error pages, which the frontend cannot read. Server errors are left alone so
 * they keep their trace in dev and their log entry everywhere.
 */
#[AsEventListener]
final class JsonErrorSubscriber
{
    public function __invoke(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api/')) {
            return;
        }

        $exception = $event->getThrowable();
        if (!$exception instanceof HttpExceptionInterface) {
            return;
        }

        // The router's own messages name the path and the class that threw; ours are for people.
        $message = $exception->getMessage();
        if ($message === '' || $exception->getPrevious() instanceof RoutingException) {
            $message = match ($exception->getStatusCode()) {
                404 => 'Nicht gefunden.',
                405 => 'Diese Methode ist hier nicht erlaubt.',
                default => 'Die Anfrage wurde abgelehnt.',
            };
        }

        $event->setResponse(new JsonResponse(['error' => $message], $exception->getStatusCode(), $exception->getHeaders()));
    }
}
