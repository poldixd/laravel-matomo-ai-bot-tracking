<?php

namespace poldixd\MatomoAIBotTracking;

use Illuminate\Support\ServiceProvider;

class MatomoAIBotTrackingServiceProvider extends ServiceProvider
{
    private const CONFIG_PATH = __DIR__.'/../config/matomo-ai-bot-tracking.php';

    public function register(): void
    {
        if ($this->app->configurationIsCached()) {
            return;
        }

        $config = $this->app['config'];
        $defaults = require self::CONFIG_PATH;
        $legacy = (array) $config->get('services.matomo', []);

        $config->set('matomo-ai-bot-tracking', array_replace(
            $defaults,
            array_intersect_key($legacy, $defaults),
            $config->get('matomo-ai-bot-tracking', []),
        ));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                self::CONFIG_PATH => config_path('matomo-ai-bot-tracking.php'),
            ], 'matomo-ai-bot-tracking-config');
        }
    }
}
