# Laravel Matomo AI Bot Tracking

Track AI bot requests from a Laravel app in Matomo.

This package adds a middleware for Laravel. It uses
a fast user-agent string check to detect AI bots and sends these requests to
Matomo with `recMode=1`.

## What It Does

The middleware tracks AI bot page requests on the server. It only tracks a request
when all of these things are true:

- The request is a `GET` request.
- The request has a `User-Agent` header.
- The user agent contains a known AI bot identifier.
- The request is not asking for JSON.
- The path is not for Livewire, Debugbar, or Telescope.

The request to Matomo contains these fields:

- `idsite`
- `rec=1`
- `recMode=1`
- `url`
- `http_status`
- `bw_bytes`
- `pf_srv`
- `ua`
- `source`

The middleware does not send `cip`. In `sync` and `defer` mode it also omits
`cdt`, so Matomo uses the time it receives the tracking request. Queue mode
includes `cdt` with the original request time to account for queue delays.

## Requirements

- PHP 8.2 or newer
- Laravel 11.24+, 12, or 13
- Matomo with bot tracking support

Matomo bot tracking needs support for the `recMode` tracking parameter.

## Installation

Install the package with Composer:

```bash
composer require poldixd/laravel-matomo-ai-bot-tracking
```

Laravel will auto-discover the service provider.

## Configuration

The package loads its [default configuration](config/matomo-ai-bot-tracking.php)
automatically. To customize it, publish the file to `config/matomo-ai-bot-tracking.php`:

```bash
php artisan vendor:publish --tag=matomo-ai-bot-tracking-config
```

Existing installations can keep their `services.matomo` settings. At startup,
the package uses them for keys missing from the application’s package config.
Before publishing, copy any custom values from `config/services.php` to your
`.env` file or transfer them to the published file, which takes precedence.

Add the values to your `.env` file:

```dotenv
MATOMO_AI_BOT_TRACKING_ENABLED=true
MATOMO_TRACKING_URL=https://matomo.example.com
MATOMO_SITE_ID=1
MATOMO_AI_BOT_TRACKING_SOURCE=laravel
MATOMO_AI_BOT_TRACKING_TIMEOUT=2
MATOMO_AI_BOT_TRACKING_MODE=sync
```

`MATOMO_TRACKING_URL` is the base URL of your Matomo installation. Do not add
`/matomo.php` here. The middleware adds it for you.

`MATOMO_AI_BOT_TRACKING_TIMEOUT` sets both the connection timeout and the total
HTTP request timeout in seconds for each attempt in all delivery modes.
Omitted or non-positive values default to 2 seconds.

### Delivery Mode

Choose how tracking requests are sent with `matomo-ai-bot-tracking.mode`:

| Mode | Behavior | Requirements |
| --- | --- | --- |
| `sync` | Sends tracking before returning the response. This is the default when `mode` is omitted. | No worker required. Matomo latency delays the response. |
| `queue` | Pushes a `TrackAIBotRequest` job to Laravel's queue. | A queue connection and a running queue worker. |
| `defer` | Uses Laravel's `defer()->always()` to send tracking after the response, including 4xx and 5xx responses. | The `InvokeDeferredCallbacks` middleware. No queue worker required. |

For example, to defer tracking without a queue:

```dotenv
MATOMO_AI_BOT_TRACKING_MODE=defer
```

With PHP-FPM, deferred tracking runs after the response has been sent to the
client. The PHP worker remains occupied until tracking finishes; `defer` does
not run tracking in a separate process. Actual response flushing depends on the
server runtime. Laravel's modern application setup registers
`Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks` globally by
default. Applications using an older `app/Http/Kernel.php` must register this
middleware in their global `$middleware` stack to use `defer` mode.

For background delivery through a queue, configure a connection such as Redis
or the database driver and run a worker:

```dotenv
MATOMO_AI_BOT_TRACKING_MODE=queue
MATOMO_AI_BOT_TRACKING_QUEUE_CONNECTION=redis
MATOMO_AI_BOT_TRACKING_QUEUE=matomo
MATOMO_AI_BOT_TRACKING_TRIES=3
MATOMO_AI_BOT_TRACKING_BACKOFF=5,10
```

```bash
php artisan queue:work redis --queue=matomo
```

If the connection or queue settings are omitted, Laravel uses its configured
default connection and that connection's default queue. A connection using the
`sync` driver still executes the job immediately and does not provide background
delivery.

`MATOMO_AI_BOT_TRACKING_TRIES` sets the total number of attempts, including
the first. Set it to 1 to disable retries. `MATOMO_AI_BOT_TRACKING_BACKOFF`
accepts a comma-separated list of delays in seconds. By default, the worker
makes up to three attempts, waiting five seconds before the second and ten
before the third. Laravel reuses the last delay for any additional retries.

The tracking payload, processing duration, endpoint and logging context are
captured before scheduling delivery. Queue jobs contain scalar data rather than
the original Laravel request or response. Queue mode additionally sends `cdt`
with the original request time in UTC, so queue delays do not shift the recorded
time. Matomo requires authentication for timestamps older than 24 hours; this
package does not send `token_auth`, so process these jobs within 24 hours.

An invalid delivery mode is reported and logged; tracking is skipped and the
original response is returned. After changing environment settings, refresh
Laravel's config cache and restart long-running queue workers as appropriate.

## Middleware Usage

Register the middleware on the routes where you want to track AI bots.

For a Laravel 11+ application, add it to the middleware configuration in
`bootstrap/app.php`:

```php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;
use poldixd\MatomoAIBotTracking\Middleware\MatomoAIBotTracking;

return Application::configure(basePath: dirname(__DIR__))
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            MatomoAIBotTracking::class,
        ]);
    })
    ->create();
```

For older Laravel applications that still use `app/Http/Kernel.php`, add it to
the `web` middleware group:

```php
protected $middlewareGroups = [
    'web' => [
        // ...
        \poldixd\MatomoAIBotTracking\Middleware\MatomoAIBotTracking::class,
    ],
];
```

## Behavior

When an AI bot request matches the rules above, the middleware waits until Laravel
has created the response and captures its tracking data. Depending on the delivery
mode, it sends immediately, defers sending, or queues a job to send a form POST to:

```text
{MATOMO_TRACKING_URL}/matomo.php
```

If tracking or scheduling fails, the user response is still returned as normal.
The error is reported through Laravel and logged with useful request details.

## Testing

Run the tests with:

```bash
composer test
```

Run the code style check with:

```bash
vendor/bin/pint --test
```

## License

MIT
