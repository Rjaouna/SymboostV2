<?php

namespace App\EventSubscriber;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/** Keeps framework exception details out of asynchronous responses. */
final class SafeAjaxExceptionSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly LoggerInterface $logger) {}

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => ['onKernelException', 64]];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if (!$this->expectsJson($request)) {
            return;
        }

        $exception = $event->getThrowable();
        $status = $exception instanceof HttpExceptionInterface
            ? $exception->getStatusCode()
            : ($exception instanceof AccessDeniedException ? JsonResponse::HTTP_FORBIDDEN : JsonResponse::HTTP_INTERNAL_SERVER_ERROR);

        if ($status >= 500) {
            $this->logger->error('Unhandled asynchronous request failure.', [
                'exception_class' => $exception::class,
                'status' => $status,
                'method' => $request->getMethod(),
                'route' => $request->attributes->get('_route'),
                'correlation_id' => $request->attributes->get('_sb_correlation_id'),
            ]);
        }

        $message = match (true) {
            $status === 401, $status === 419 => 'Votre session a expiré. Veuillez vous reconnecter.',
            $status === 403 => 'Vous n’avez pas accès à cette fonctionnalité.',
            $status === 404 => 'Ce contenu n’est plus disponible. Actualisez la liste pour vérifier.',
            $status === 408, $status === 504 => 'Le serveur met du temps à répondre. Réessayez dans un instant.',
            $status === 422 => 'Vérifiez les informations saisies, puis réessayez.',
            $status === 429 => 'Trop de demandes ont été envoyées. Réessayez dans un instant.',
            $status >= 500 => 'Service momentanément indisponible. Réessayez dans un instant.',
            default => 'Une difficulté temporaire est survenue. Réessayez dans un instant.',
        };

        $response = new JsonResponse(
            ['success' => false, 'message' => $message],
            $status,
            ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff'],
        );
        $event->setResponse($response);
    }

    private function expectsJson(Request $request): bool
    {
        return $request->isXmlHttpRequest()
            || str_contains(strtolower($request->headers->get('Accept', '')), 'application/json');
    }
}
