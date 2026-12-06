<?php

declare(strict_types=1);

namespace SymSvel\Core\Http;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/** Transport metadata only; no Settings, database or deployment dependency. */
final class MaintenanceResponseSubscriber implements EventSubscriberInterface
{
    public const STATE_ATTRIBUTE = '_symsvel_functional_maintenance';
    public const STATE_HEADER = 'X-SymSvel-Maintenance';
    public const MODE_HEADER = 'X-SymSvel-Maintenance-Mode';

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => ['onResponse', 10]];
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        $path = rawurldecode($request->getPathInfo());
        if (!preg_match('~^/(?:api|apibo|apiopen)(?:/|$)~D', $path) || $request->isMethod('OPTIONS')) {
            return;
        }

        // Settings owns the state snapshot. Do not invent a negative state
        // for missing providers, failed reads or errors before request routing.
        $active = $request->attributes->get(self::STATE_ATTRIBUTE);
        if (!is_bool($active)) {
            return;
        }
        $response = $event->getResponse();
        $response->headers->set(self::STATE_HEADER, $active ? 'true' : 'false');
        $response->headers->remove(self::MODE_HEADER);
        if ($active) {
            $response->headers->set(self::MODE_HEADER, 'functional');
        }
        // A cached state can strand a client in maintenance or show stale
        // availability. Never cache responses carrying the live state.
        $response->headers->set('Cache-Control', 'no-store');

        // Preserve lists, streams, binary files, 204, 304, redirects, HEAD,
        // protocol documents and non-JSON responses. They use the header.
        if (!$response instanceof JsonResponse || $request->isMethod('HEAD')
            || $response->isEmpty() || $response->isRedirection()
            || $response->headers->has('Content-Disposition')
            || $response->headers->has('Content-Encoding')
            || !str_starts_with(strtolower($response->headers->get('Content-Type', '')), 'application/json')
            || preg_match('~^/(?:api|apibo|apiopen)/doc(?:[./]|$)~D', $path)) {
            return;
        }

        $content = $response->getContent();
        if (!is_string($content)) {
            return;
        }
        try {
            $object = json_decode($content, false, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            return;
        }
        if (!$object instanceof \stdClass || property_exists($object, 'openapi') || property_exists($object, 'swagger')) {
            return;
        }
        // The maintenance key is reserved. The functional 503 already
        // includes it. Do not create duplicates or re-encode business JSON
        // (large integers and decimal formatting must remain untouched).
        if (property_exists($object, 'maintenance')) {
            return;
        }
        $body = ltrim($content);
        $tail = substr($body, 1);
        $prefix = '{"maintenance":'.($active ? 'true' : 'false');
        $response->setContent($prefix.(trim($tail) === '}' ? '}' : ','.$tail));
        foreach (['Content-Length', 'ETag', 'Content-MD5', 'Digest', 'Content-Digest'] as $header) {
            $response->headers->remove($header);
        }
    }
}
