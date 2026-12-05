<?php

namespace poldixd\MatomoAIBotTracking\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use poldixd\MatomoAIBotTracking\MatomoTracker;

class TrackAIBotRequest implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $trackingUrl,
        public array $payload,
        public array $context,
    ) {}

    public function handle(MatomoTracker $tracker): void
    {
        // Let the queue worker retry or fail the job according to its configuration.
        $tracker->send($this->trackingUrl, $this->payload, $this->context, throwOnFailure: true);
    }
}
