<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Minimal CORS for the MVP front-end. Reads allowed origin pattern from CORS_ALLOW_ORIGIN env.
 * For production, use nelmio/cors-bundle.
 */
final class CorsListener implements EventSubscriberInterface
{
    public function __construct(private readonly string $allowOriginPattern = '#.*#')
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onRequest', 9999],
            KernelEvents::RESPONSE => ['onResponse', -9999],
        ];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        if ($request->getMethod() !== 'OPTIONS') {
            return;
        }

        $response = new Response('', 204);
        $this->applyCorsHeaders($request->headers->get('Origin'), $response);
        $event->setResponse($response);
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $this->applyCorsHeaders($event->getRequest()->headers->get('Origin'), $event->getResponse());
    }

    private function applyCorsHeaders(?string $origin, Response $response): void
    {
        if ($origin === null) {
            return;
        }

        // Use the pattern as-is; default permissive for MVP.
        $pattern = $this->normalizePattern($this->allowOriginPattern);
        if (!@preg_match($pattern, $origin)) {
            return;
        }

        $response->headers->set('Access-Control-Allow-Origin', $origin);
        $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
        $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Authorization');
        $response->headers->set('Access-Control-Max-Age', '600');
        $response->headers->set('Vary', 'Origin');
    }

    private function normalizePattern(string $raw): string
    {
        if ($raw === '') {
            return '#.*#';
        }
        if ($raw[0] === '/' || $raw[0] === '#' || $raw[0] === '~') {
            return $raw;
        }
        return '#' . $raw . '#';
    }
}
