<?php declare(strict_types=1);

namespace NaFreilich\Blog\Service;

use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Typed access to the plugin configuration (NfBlog.config.*).
 */
class BlogConfig
{
    private const PREFIX = 'NfBlog.config.';

    public function __construct(private readonly SystemConfigService $systemConfig)
    {
    }

    public function bool(string $key, ?string $salesChannelId, bool $default = false): bool
    {
        $value = $this->systemConfig->get(self::PREFIX . $key, $salesChannelId);

        return $value === null ? $default : (bool) $value;
    }

    public function int(string $key, ?string $salesChannelId, int $default = 0): int
    {
        $value = $this->systemConfig->get(self::PREFIX . $key, $salesChannelId);

        return is_numeric($value) ? (int) $value : $default;
    }

    public function string(string $key, ?string $salesChannelId): ?string
    {
        $value = $this->systemConfig->get(self::PREFIX . $key, $salesChannelId);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
