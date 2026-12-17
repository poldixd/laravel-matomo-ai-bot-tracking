<?php

namespace poldixd\MatomoAIBotTracking;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\RequestException;
use Throwable;

class MatomoTracker
{
    public function __construct(
        protected HttpFactory $http,
    ) {}

    public function send(string $trackingUrl, array $payload, array $context, bool $throwOnFailure = false): void
    {
        try {
            $timeout = (float) config('matomo-ai-bot-tracking.timeout', 2);
            if ($timeout <= 0) {
                $timeout = 2;
            }

            $this->http
                ->asForm()
                ->timeout($timeout)
                ->connectTimeout($timeout)
                ->acceptJson()
                ->post($trackingUrl, $payload)
                ->throw();
        } catch (Throwable $exception) {
            $this->reportFailure($exception, $context);

            if ($throwOnFailure) {
                throw $exception;
            }
        }
    }

    public function reportFailure(Throwable $exception, array $context): void
    {
        report($exception);

        if ($exception instanceof RequestException) {
            $context['matomo_response_status'] = $exception->response->status();
            $context['matomo_response_body'] = substr($exception->response->body(), 0, 1000);
        }

        logger()->warning('Matomo AI bot tracking failed.', array_merge($context, [
            'exception' => $exception::class,
            'message' => $exception->getMessage(),
        ]));
    }
}
