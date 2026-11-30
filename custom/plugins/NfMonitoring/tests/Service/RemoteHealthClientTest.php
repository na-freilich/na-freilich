<?php declare(strict_types=1);

namespace Nf\Monitoring\Tests\Service;

use Nf\Monitoring\Service\RemoteHealthClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;

class RemoteHealthClientTest extends TestCase
{
    public function testFailedProductPageIsReportedWithUrl(): void
    {
        $body = json_encode([
            'checks' => [
                [
                    'name' => 'AdministrationReadiness',
                    'status' => 'OK',
                    'healthy' => true,
                    'message' => 'ok',
                    'extra' => [],
                ],
                [
                    'name' => 'ProductDetailReadiness',
                    'status' => 'FAILURE',
                    'healthy' => false,
                    'message' => 'Some or all product detail pages are unhealthy.',
                    'extra' => [[
                        'storefrontUrl' => 'http://shop.example/Hauptprodukt/SWDEMO10002',
                        'responseCode' => 400,
                        'responseTime' => 0.2,
                        'errorMessage' => 'No context or locale given. with these parameters: {"x":1}',
                    ]],
                ],
            ],
        ], \JSON_THROW_ON_ERROR);

        $verdict = $this->client()->interpret(200, $body);

        $this->assertFalse($verdict['healthy']);
        $this->assertStringContainsString('http://shop.example/Hauptprodukt/SWDEMO10002 HTTP 400', $verdict['message']);
        $this->assertStringNotContainsString('with these parameters', $verdict['message']);
        $this->assertSame('ProductDetailReadiness', $verdict['checks'][1]['name']);
    }

    public function testHttpErrorDoesNotLookLikeAHealthReport(): void
    {
        $verdict = $this->client()->interpret(401, '{"errors":[{"detail":"Missing \\"Authorization\\" header"}]}');

        $this->assertFalse($verdict['healthy']);
        $this->assertSame([], $verdict['checks']);
        $this->assertStringContainsString('HTTP 401', $verdict['message']);
    }

    public function testPassingChecksAreHealthy(): void
    {
        $body = json_encode([
            'checks' => [
                ['name' => 'AdministrationReadiness', 'status' => 'OK', 'healthy' => true, 'message' => 'ok'],
                ['name' => 'SkippedOne', 'status' => 'SKIPPED', 'healthy' => true, 'message' => 'skipped'],
            ],
        ], \JSON_THROW_ON_ERROR);

        $verdict = $this->client()->interpret(200, $body);

        $this->assertTrue($verdict['healthy']);
        $this->assertCount(1, $verdict['checks']);
    }

    private function client(): RemoteHealthClient
    {
        return new RemoteHealthClient(new MockHttpClient());
    }
}
