<?php

namespace App\EventListener;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Http\Event\LogoutEvent;

class ApiListener
{
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    /**
     * CSRF protection for the session-cookie API: browsers do not send custom headers on
     * cross-site form posts, and SameSite cookies cover the rest.
     */
    #[AsEventListener(event: KernelEvents::REQUEST, priority: 20)]
    public function requireAjaxHeader(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !str_starts_with($request->getPathInfo(), '/api/') || $request->isMethodSafe()) {
            return;
        }
        if ($request->headers->get('X-Requested-With') !== 'XMLHttpRequest') {
            $event->setResponse(new JsonResponse(['error' => 'Missing X-Requested-With header.'], Response::HTTP_FORBIDDEN));
        }
    }

    /** API errors are returned as {"error": "..."} JSON. */
    #[AsEventListener(event: KernelEvents::EXCEPTION, priority: -10)]
    public function jsonErrors(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api/')) {
            return;
        }
        $e = $event->getThrowable();
        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $message = $e->getMessage() !== '' ? $e->getMessage() : (Response::$statusTexts[$status] ?? 'Error');
            if ($status === Response::HTTP_FORBIDDEN && str_contains($message, 'Access Denied')) {
                $message = 'You are not allowed to do this.';
            }
            $event->setResponse(new JsonResponse(['error' => $message], $status, $e->getHeaders()));

            return;
        }

        $this->logger->critical('Uncaught exception: {message}', ['message' => $e->getMessage(), 'exception' => $e]);
        $event->setResponse(new JsonResponse(['error' => 'Something went wrong on the server.'], Response::HTTP_INTERNAL_SERVER_ERROR));
    }

    #[AsEventListener(event: LogoutEvent::class)]
    public function jsonLogout(LogoutEvent $event): void
    {
        $event->setResponse(new JsonResponse(['ok' => true]));
    }
}
