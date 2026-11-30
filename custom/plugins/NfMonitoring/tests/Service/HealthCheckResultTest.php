<?php declare(strict_types=1);

namespace Nf\Monitoring\Tests\Service;

use Nf\Monitoring\Service\HealthCheckResult;
use PHPUnit\Framework\TestCase;

class HealthCheckResultTest extends TestCase
{
    public function testHealthyResultIsOk(): void
    {
        $result = new HealthCheckResult(true, 200, 'All system health checks passed.', 'https://shop.example');

        $this->assertSame(HealthCheckResult::LEVEL_OK, $result->level());
    }

    public function testReachableShopWithFailedCheckIsWarning(): void
    {
        $result = new HealthCheckResult(false, 200, 'ProductDetailReadiness failed.', 'https://shop.example');

        $this->assertSame(HealthCheckResult::LEVEL_WARNING, $result->level());
    }

    public function testDeniedRequestIsError(): void
    {
        $result = new HealthCheckResult(false, 401, 'Request failed with HTTP 401.', 'https://shop.example');

        $this->assertSame(HealthCheckResult::LEVEL_ERROR, $result->level());
    }

    public function testUnreachableShopIsError(): void
    {
        $result = new HealthCheckResult(false, null, 'The shop could not be reached.', 'https://shop.example');

        $this->assertSame(HealthCheckResult::LEVEL_ERROR, $result->level());
    }
}
