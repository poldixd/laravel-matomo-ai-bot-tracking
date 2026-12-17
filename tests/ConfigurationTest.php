<?php

use poldixd\MatomoAIBotTracking\MatomoAIBotTrackingServiceProvider;

it('loads the package defaults without publishing the config', function () {
    expect(config('matomo-ai-bot-tracking.enabled'))->toBeFalse()
        ->and(config('matomo-ai-bot-tracking.timeout'))->toBe(2)
        ->and(config('matomo-ai-bot-tracking.tries'))->toBe(3)
        ->and(config('matomo-ai-bot-tracking.backoff'))->toBe([5, 10])
        ->and(config('matomo-ai-bot-tracking.mode'))->toBe('sync');
});

it('uses legacy settings only for missing package settings', function () {
    config([
        'services.matomo' => ['site_id' => 42, 'timeout' => 9, 'unrelated' => true],
        'matomo-ai-bot-tracking' => ['timeout' => 5],
    ]);

    (new MatomoAIBotTrackingServiceProvider(app()))->register();

    expect(config('matomo-ai-bot-tracking.site_id'))->toBe(42)
        ->and(config('matomo-ai-bot-tracking.timeout'))->toBe(5)
        ->and(config('matomo-ai-bot-tracking'))->not->toHaveKey('unrelated');
});

it('registers the package config for publishing', function () {
    $paths = MatomoAIBotTrackingServiceProvider::pathsToPublish(
        MatomoAIBotTrackingServiceProvider::class,
        'matomo-ai-bot-tracking-config',
    );

    expect(array_values($paths))->toBe([config_path('matomo-ai-bot-tracking.php')])
        ->and(realpath(array_key_first($paths)))->toBe(dirname(__DIR__).'/config/matomo-ai-bot-tracking.php');
});
