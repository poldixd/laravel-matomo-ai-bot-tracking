<?php

use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use poldixd\MatomoAIBotTracking\Jobs\TrackAIBotRequest;
use poldixd\MatomoAIBotTracking\Middleware\MatomoAIBotTracking;
use Symfony\Component\HttpFoundation\Response;

beforeEach(function () {
    Http::preventStrayRequests();
    Config::set('matomo-ai-bot-tracking', [
        'enabled' => true,
        'tracking_url' => 'https://matomo.example.test',
        'site_id' => 42,
        'source' => 'laravel-test',
    ]);
});

function trackingDeliveryRequest(string $userAgent = 'ChatGPT-User/1.0'): Request
{
    $request = Request::create('https://example.test/article?q=test', 'GET');
    $request->headers->set('User-Agent', $userAgent);

    return $request;
}

it('applies the Matomo timeout to both the connection and the request', function (?string $configured, float $expected) {
    if ($configured !== null) {
        Config::set('matomo-ai-bot-tracking.timeout', $configured);
    }

    $options = [];
    Http::fake(function ($request, $requestOptions) use (&$options) {
        $options = $requestOptions;

        return Http::response();
    });

    (new MatomoAIBotTracking(app(Factory::class)))
        ->handle(trackingDeliveryRequest(), fn () => new Response('Hello'));

    expect($options['timeout'])->toEqual($expected)
        ->and($options['connect_timeout'])->toEqual($expected);
})->with([[null, 2], ['4.5', 4.5], ['0', 2]]);

it('sends explicitly synchronous tracking before returning the original response', function () {
    Http::fake();
    Queue::fake();
    Config::set('matomo-ai-bot-tracking.mode', 'sync');
    $original = new Response('Hello');

    $response = (new MatomoAIBotTracking(app(Factory::class)))
        ->handle(trackingDeliveryRequest(), fn () => $original);

    expect($response)->toBe($original);
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request['recMode'] === 1 && ! isset($request['cdt']));
    Queue::assertNothingPushed();
    expect(app(DeferredCallbackCollection::class))->toHaveCount(0);
});

it('queues tracking on the default or configured connection and queue', function (?string $connection, ?string $queue) {
    Http::fake();
    Queue::fake();
    Config::set('matomo-ai-bot-tracking.mode', 'queue');
    Config::set('matomo-ai-bot-tracking.queue_connection', $connection);
    Config::set('matomo-ai-bot-tracking.queue', $queue);
    $original = new Response('Hello', 404);

    $response = (new MatomoAIBotTracking(app(Factory::class)))
        ->handle(trackingDeliveryRequest(), fn () => $original);

    expect($response)->toBe($original);
    Http::assertNothingSent();
    Queue::assertPushed(TrackAIBotRequest::class, 1);
    Queue::assertPushed(TrackAIBotRequest::class, function ($job) use ($connection, $queue) {
        expect($job->connection)->toBe($connection)
            ->and($job->queue)->toBe($queue)
            ->and($job->payload['http_status'])->toBe(404)
            ->and($job->payload['cdt'])->toMatch('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/')
            ->and(serialize($job))->not->toContain(Request::class, Response::class);

        return true;
    });
    expect(app(DeferredCallbackCollection::class))->toHaveCount(0);
})->with([[null, null], ['redis', 'matomo']]);

it('delivers a serialized database queue job using the original tracking snapshot', function (array $settings, int $tries, string $backoff) {
    Http::fake();
    Config::set($settings);
    Config::set('matomo-ai-bot-tracking.mode', 'queue');
    Config::set('matomo-ai-bot-tracking.queue', 'matomo');
    Config::set('queue.default', 'matomo-test');
    Config::set('queue.connections.matomo-test', [
        'driver' => 'database',
        'connection' => 'testing',
        'table' => 'jobs',
        'queue' => 'default',
        'retry_after' => 60,
    ]);
    Config::set('database.connections.testing', [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
    ]);
    Schema::connection('testing')->create('jobs', function (Blueprint $table) {
        $table->bigIncrements('id');
        $table->string('queue')->index();
        $table->longText('payload');
        $table->unsignedTinyInteger('attempts');
        $table->unsignedInteger('reserved_at')->nullable();
        $table->unsignedInteger('available_at');
        $table->unsignedInteger('created_at');
    });

    $request = trackingDeliveryRequest();
    $response = new Response('Hello', 404);
    (new MatomoAIBotTracking(app(Factory::class)))->handle($request, fn () => $response);
    Http::assertNothingSent();

    $job = Queue::connection()->pop('matomo');
    expect($job)->not->toBeNull();
    expect($job->maxTries())->toBe($tries)
        ->and($job->backoff())->toBe($backoff);
    $snapshot = unserialize($job->payload()['data']['command']);

    // Neither later config changes nor mutations of the HTTP objects may change the job.
    Config::set('matomo-ai-bot-tracking.tracking_url', 'https://changed.example.test');
    Config::set('matomo-ai-bot-tracking.site_id', 999);
    Config::set('matomo-ai-bot-tracking.source', 'changed');
    $request->headers->set('User-Agent', 'changed');
    $response->setContent('changed')->setStatusCode(200);
    $job->fire();

    Http::assertSentCount(1);
    Http::assertSent(fn ($sent) => $sent->url() === 'https://matomo.example.test/matomo.php'
        && $sent->data() === $snapshot->payload
        && $sent['idsite'] === 42
        && $sent['source'] === 'laravel-test'
        && $sent['ua'] === 'ChatGPT-User/1.0'
        && $sent['http_status'] === 404
        && $sent['bw_bytes'] === 5);
    expect(Queue::connection()->pop('matomo'))->toBeNull();
})->with([
    'default retries' => [[], 3, '5,10'],
    'custom retries' => [[
        'matomo-ai-bot-tracking.tries' => 4,
        'matomo-ai-bot-tracking.backoff' => [2, 8, 20],
    ], 4, '2,8,20'],
]);

it('defers a tracking snapshot until termination including error responses', function (int $status) {
    Http::fake();
    Queue::fake();
    Config::set('matomo-ai-bot-tracking.mode', 'defer');
    $request = trackingDeliveryRequest();
    $original = new Response('Hello', $status);
    $response = (new MatomoAIBotTracking(app(Factory::class)))
        ->handle($request, fn () => $original);

    expect($response)->toBe($original);
    Http::assertNothingSent();
    Queue::assertNothingPushed();
    expect(app(DeferredCallbackCollection::class))->toHaveCount(1);

    Config::set('matomo-ai-bot-tracking.tracking_url', 'https://changed.example.test');
    Config::set('matomo-ai-bot-tracking.site_id', 999);
    $request->headers->set('User-Agent', 'changed');
    $original->setContent('changed');
    (new InvokeDeferredCallbacks)->terminate($request, $response);

    Http::assertSentCount(1);
    Http::assertSent(fn ($sent) => $sent->url() === 'https://matomo.example.test/matomo.php'
        && $sent['idsite'] === 42
        && $sent['ua'] === 'ChatGPT-User/1.0'
        && $sent['http_status'] === $status
        && $sent['bw_bytes'] === 5);
    expect(app(DeferredCallbackCollection::class))->toHaveCount(0);
})->with([200, 404, 500]);

it('logs deferred delivery failures without losing the response', function () {
    Http::fake(fn () => throw new ConnectionException('Matomo unavailable'));
    Log::spy();
    Config::set('matomo-ai-bot-tracking.mode', 'defer');
    $request = trackingDeliveryRequest();
    $original = new Response('Hello');
    $response = (new MatomoAIBotTracking(app(Factory::class)))
        ->handle($request, fn () => $original);

    (new InvokeDeferredCallbacks)->terminate($request, $response);

    expect($response)->toBe($original);
    Log::shouldHaveReceived('warning')->once()->with(
        'Matomo AI bot tracking failed.',
        Mockery::on(fn ($context) => $context['user_agent'] === 'ChatGPT-User/1.0'),
    );
});

it('propagates failed queued deliveries so the worker can retry them', function (string $failure) {
    if ($failure === 'connection') {
        Http::fake(fn () => throw new ConnectionException('Matomo unavailable'));
    } else {
        Http::fake(['*' => Http::response('Matomo unavailable', 503)]);
    }

    Log::spy();
    Queue::fake();
    Config::set('matomo-ai-bot-tracking.mode', 'queue');
    (new MatomoAIBotTracking(app(Factory::class)))
        ->handle(trackingDeliveryRequest(), fn () => new Response('Hello'));
    $job = Queue::pushed(TrackAIBotRequest::class)->first();

    expect(fn () => app()->call([$job, 'handle']))
        ->toThrow($failure === 'connection' ? ConnectionException::class : RequestException::class);
    Log::shouldHaveReceived('warning')->once();
})->with(['connection', 'http']);

it('preserves the response if pushing the queue job fails', function () {
    Http::fake();
    Log::spy();
    Config::set('matomo-ai-bot-tracking.mode', 'queue');
    $this->mock(Dispatcher::class)
        ->shouldReceive('dispatch')->once()->andThrow(new RuntimeException('Queue unavailable'));
    $original = new Response('Hello');

    $response = (new MatomoAIBotTracking(app(Factory::class)))
        ->handle(trackingDeliveryRequest(), fn () => $original);

    expect($response)->toBe($original);
    Http::assertNothingSent();
    Log::shouldHaveReceived('warning')->once()->with(
        'Matomo AI bot tracking failed.',
        Mockery::on(fn ($context) => $context['message'] === 'Queue unavailable'),
    );
});

it('does not schedule excluded requests in any delivery mode', function (string $mode, bool $enabled) {
    Http::fake();
    Queue::fake();
    Config::set('matomo-ai-bot-tracking.mode', $mode);
    Config::set('matomo-ai-bot-tracking.enabled', $enabled);
    $request = trackingDeliveryRequest($enabled ? 'Mozilla/5.0' : 'ChatGPT-User/1.0');

    (new MatomoAIBotTracking(app(Factory::class)))->handle($request, fn () => new Response('Hello'));

    Http::assertNothingSent();
    Queue::assertNothingPushed();
    expect(app(DeferredCallbackCollection::class))->toHaveCount(0);
})->with(['sync', 'queue', 'defer'])->with([true, false]);

it('reports an invalid mode and preserves the response', function () {
    Http::fake();
    Queue::fake();
    Log::spy();
    Config::set('matomo-ai-bot-tracking.mode', 'invalid');
    $original = new Response('Hello');

    $response = (new MatomoAIBotTracking(app(Factory::class)))
        ->handle(trackingDeliveryRequest(), fn () => $original);

    expect($response)->toBe($original);
    Http::assertNothingSent();
    Queue::assertNothingPushed();
    Log::shouldHaveReceived('warning')->once()->with(
        'Matomo AI bot tracking failed.',
        Mockery::on(fn ($context) => $context['exception'] === InvalidArgumentException::class),
    );
});
