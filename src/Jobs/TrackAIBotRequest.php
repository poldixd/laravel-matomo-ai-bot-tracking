<?php

namespace poldixd\MatomoAIBotTracking\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use poldixd\MatomoAIBotTracking\MatomoTracker;

class TrackAIBotRequest implements ShouldQueue
{
    use Queueable;

    public int $tries;

    public array $backoff;

    public function __construct(
        public string $trackingUrl,
        public array $payload,
        public array $context,
    ) {
        $this->tries = max(1, (int) config('matomo-ai-bot-tracking.tries', 3));
        $this->backoff = array_map(
            static fn ($seconds): int => max(0, (int) $seconds),
            (array) config('matomo-ai-bot-tracking.backoff', [5, 10]),
        );
    }

    public function handle(MatomoTracker $tracker): void
    {
        $tracker->send($this->trackingUrl, $this->payload, $this->context, throwOnFailure: true);
    }
}
