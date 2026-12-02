<?php

declare(strict_types=1);

namespace SymSvel\Core\Tests;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use SymSvel\Core\Http\ApiResponse;
use SymSvel\Core\Http\MaintenanceResponseSubscriber;

final class MaintenanceResponseSubscriberTest extends TestCase
{
    private function decorate(Response $response, ?bool $active, string $path = '/api/orders', string $method = 'GET', int $type = HttpKernelInterface::MAIN_REQUEST): Response
    {
        $request = Request::create($path, $method);
        if ($active !== null) {
            $request->attributes->set(MaintenanceResponseSubscriber::STATE_ATTRIBUTE, $active);
        }
        $event = new ResponseEvent($this->createStub(HttpKernelInterface::class), $request, $type, $response);
        (new MaintenanceResponseSubscriber())->onResponse($event);

        return $event->getResponse();
    }

    public function testSuccessAndErrorKeepTheirExistingEnvelope(): void
    {
        $response = $this->decorate(ApiResponse::success(['id' => 1]), false);
        self::assertSame('{"maintenance":false,"data":{"id":1}}', $response->getContent());
        self::assertSame('false', $response->headers->get(MaintenanceResponseSubscriber::STATE_HEADER));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $response = $this->decorate(ApiResponse::error('invalid', 'field.invalid', 422, ['field' => 'required']), false);
        self::assertSame(['maintenance' => false, 'error' => ['code' => 'invalid', 'message' => 'field.invalid', 'violations' => ['field' => 'required']]], json_decode((string) $response->getContent(), true));
    }

    public function testFlatAuthenticationAndHealthResponsesKeepTheirShape(): void
    {
        $response = $this->decorate(new JsonResponse(['access_token' => 'token', 'token_type' => 'Bearer']), true, '/apibo/auth/browser/refresh', 'POST');
        self::assertSame('{"maintenance":true,"access_token":"token","token_type":"Bearer"}', $response->getContent());
        self::assertSame('functional', $response->headers->get(MaintenanceResponseSubscriber::MODE_HEADER));
        $response = $this->decorate(ApiResponse::success(['status' => 'ok']), true, '/api/health');
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"maintenance":true,"data":{"status":"ok"}}', $response->getContent());
    }

    public function testExistingMaintenanceResponseIsNotDuplicated(): void
    {
        $payload = ['maintenance' => true, 'maintenance_mode' => 'functional', 'error' => ['code' => 'maintenance']];
        $response = $this->decorate(new JsonResponse($payload, 503), true);
        self::assertSame($payload, json_decode((string) $response->getContent(), true));
        self::assertSame('true', $response->headers->get(MaintenanceResponseSubscriber::STATE_HEADER));
    }

    public function testJsonNumbersAndNestedObjectBytesAreNotReencoded(): void
    {
        $json = '{"data":{"large":123456789012345678901234567890,"amount":12.00,"object":{}}}';
        $response = $this->decorate(new JsonResponse($json, 200, ['Content-Length' => strlen($json), 'ETag' => '"old"'], true), false);
        self::assertSame('{"maintenance":false,'.substr($json, 1), $response->getContent());
        self::assertFalse($response->headers->has('Content-Length'));
        self::assertFalse($response->headers->has('ETag'));
        self::assertSame('{"maintenance":false}', $this->decorate(new JsonResponse('{}', 200, [], true), false)->getContent());
    }

    public function testHeaderOnlyForUnmodifiedResponseTypes(): void
    {
        $responses = [
            [ApiResponse::noContent(), '/api/orders', 'DELETE'],
            [new Response('', 304), '/api/orders', 'GET'],
            [new JsonResponse([1, 2]), '/api/orders', 'GET'],
            [new JsonResponse(['openapi' => '3.1.0']), '/api/doc.json', 'GET'],
            [new JsonResponse(['id' => 1]), '/api/orders', 'HEAD'],
            [new JsonResponse(['id' => 1], 200, ['Content-Disposition' => 'attachment']), '/api/orders', 'GET'],
            [new Response('file', 200, ['Content-Type' => 'application/pdf']), '/api/orders', 'GET'],
            [new StreamedResponse(static function (): void {}), '/api/orders', 'GET'],
        ];
        foreach ($responses as [$response, $path, $method]) {
            $content = $response->getContent();
            $response = $this->decorate($response, true, $path, $method);
            self::assertSame($content, $response->getContent());
            self::assertSame('true', $response->headers->get(MaintenanceResponseSubscriber::STATE_HEADER));
        }
    }

    public function testUnknownStateAndUnrelatedRequestsAreNotInvented(): void
    {
        foreach ([
            [null, '/api/orders', 'GET', HttpKernelInterface::MAIN_REQUEST],
            [true, '/other', 'GET', HttpKernelInterface::MAIN_REQUEST],
            [true, '/api/orders', 'OPTIONS', HttpKernelInterface::MAIN_REQUEST],
            [true, '/api/orders', 'GET', HttpKernelInterface::SUB_REQUEST],
        ] as [$state, $path, $method, $type]) {
            $response = $this->decorate(new JsonResponse(['error' => ['code' => 'maintenance_state_unavailable']], 503), $state, $path, $method, $type);
            self::assertFalse($response->headers->has(MaintenanceResponseSubscriber::STATE_HEADER));
            self::assertStringNotContainsString('"maintenance":', (string) $response->getContent());
        }
    }
}
