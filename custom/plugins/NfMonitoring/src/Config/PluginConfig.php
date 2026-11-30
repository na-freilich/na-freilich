<?php declare(strict_types=1);

namespace Nf\Monitoring\Config;

final class PluginConfig
{
    public const string ACTIVE = 'NfMonitoring.config.active';

    public const string INTERVAL_MINUTES = 'NfMonitoring.config.intervalMinutes';


    public const string REPEAT_WHILE_UNHEALTHY = 'NfMonitoring.config.repeatWhileUnhealthy';

    public const int DEFAULT_INTERVAL_MINUTES = 15;

    private function __construct()
    {
    }
}
