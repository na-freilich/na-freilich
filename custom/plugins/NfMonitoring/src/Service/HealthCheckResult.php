<?php declare(strict_types=1);

namespace Nf\Monitoring\Service;

final class HealthCheckResult
{
    public const string LEVEL_OK = 'ok';

    public const string LEVEL_WARNING = 'warning';

    public const string LEVEL_ERROR = 'error';

    /**
     * @param list<array<string, mixed>> $checks
     */
    public function __construct(
        public readonly bool $healthy,
        public readonly ?int $httpStatus,
        public readonly string $message,
        public readonly string $baseUrl,
        public readonly array $checks = [],
        public readonly ?int $durationMs = null,
    ) {
    }

    public function level(): string
    {
        if ($this->healthy) {
            return self::LEVEL_OK;
        }

        if ($this->httpStatus !== null && $this->httpStatus >= 200 && $this->httpStatus < 400) {
            return self::LEVEL_WARNING;
        }

        return self::LEVEL_ERROR;
    }
}
