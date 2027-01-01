<?php

namespace poldixd\MatomoAIBotTracking\Middleware;

use Closure;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use InvalidArgumentException;
use poldixd\MatomoAIBotTracking\Jobs\TrackAIBotRequest;
use poldixd\MatomoAIBotTracking\MatomoTracker;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

use function Illuminate\Support\defer;

class MatomoAIBotTracking
{
    protected const AI_BOT_USER_AGENT_NEEDLES = [
        '__usage_ai-training',
        'addsearchbot',
        'agentdatabot',
        'agenttimes',
        'agi-agent',
        'ai2bot',
        'ai2bot-deepresearcheval',
        'ai2bot-dolma',
        'aihitbot',
        'aiwebindex',
        'amazon-kendra',
        'amazon-qbusiness',
        'amazonbot',
        'amazonbuyforme',
        'amzn-searchbot',
        'amzn-user',
        'andibot',
        'anomura',
        'anthropic-ai',
        'apifybot',
        'apifywebsitecontentcrawler',
        'applebot',
        'applebot-extended',
        'aranet-searchbot',
        'atlassian-bot',
        'awario',
        'azureai-searchbot',
        'bedrockbot',
        'bigsur.ai',
        'bixelbot',
        'bravebot',
        'brightbot',
        'brightbot-1.0',
        'buddybot',
        'bytespider',
        'cartai-agentic-commerce',
        'ccbot',
        'channel3bot',
        'chatglm-spider',
        'chatgpt-agent',
        'chatgpt-user',
        'claritybot',
        'claude-agent',
        'claude-code',
        'claude-searchbot',
        'claude-user',
        'claude-web',
        'claudebot',
        'cledarabot',
        'cloudflare-autorag',
        'cloudflarebrowserrenderingcrawler',
        'cloudvertexbot',
        'code',
        'codex',
        'cohere-ai',
        'cohere-training-data-crawler',
        'cotoyogi',
        'cragcrawler',
        'crawl4ai',
        'crawlspace',
        'cursor',
        'datenbank-crawler',
        'deepseekbot',
        'devin',
        'diffbot',
        'diffbot-user',
        'dot',
        'doubaobot',
        'duckassistbot',
        'echobot-bot',
        'echoboxbot',
        'elevenlabsbot',
        'elevenlabscrawler',
        'erniebot',
        'exabot',
        'exasearchbot',
        'exauser',
        'facebookbot',
        'facebookexternalhit',
        'factset_spyderbot',
        'firecrawlagent',
        'freeserpaibot',
        'friendlycrawler',
        'geisthaus-pagefetcher',
        'gemini-deep-research',
        'generalretrievalbot',
        'google-agent',
        'google-cloudvertexbot',
        'google-extended',
        'google-firebase',
        'google-gemini-cli',
        'google-gemininotebook',
        'google-notebooklm',
        'googleagent-mariner',
        'googleagent-urlcontext',
        'googleother',
        'googleother-image',
        'googleother-video',
        'gptbot',
        'grok-bot',
        'grokappandroid',
        'grokbot',
        'haiku-searchbot',
        'harkbot',
        'hatchfeed',
        'henkbot',
        'hunyuan',
        'iaskbot',
        'iaskspider',
        'icc-crawler',
        'imagesiftbot',
        'imagespider',
        'img2dataset',
        'instinct',
        'isscyberriskcrawler',
        'kagi-fetcher',
        'kangaroo-bot',
        'keenablebot',
        'kimi-agent',
        'kimi-searchbot',
        'kimi-user',
        'kimibot',
        'klaviyoaibot',
        'kunatocrawler',
        'laion-huggingface-processor',
        'laiondownloader',
        'lcc',
        'lightpanda',
        'liner-user',
        'linerbot',
        'linguee-bot',
        'linkupbot',
        'manus-user',
        'meta-externalagent',
        'meta-externalfetcher',
        'meta-webindexer',
        'minimaxagent',
        'mistralai-index',
        'mistralai-training',
        'mistralai-user',
        'moonshotbot',
        'mozilla-tabstack',
        'muse',
        'mycentralaiscraperbot',
        'nagetbot',
        'nbot',
        'netestate-imprint-crawler',
        'newsai',
        'notebooklm',
        'novaact',
        'oai-adsbot',
        'oai-searchbot',
        'omgili',
        'omgilibot',
        'openai',
        'opencode',
        'operator',
        'pangubot',
        'panscient',
        'panscient.com',
        'payhawk-invoice-fetching-agent',
        'perplexity-user',
        'perplexitybot',
        'petalbot',
        'phindbot',
        'poggio-citations',
        'poseidon-research-crawler',
        'qodercli',
        'qualifiedbot',
        'querit-searchbot',
        'queritbot',
        'quillbot',
        'quillbot.com',
        'qwenbot',
        'reflectionbot',
        'sbintuitionsbot',
        'scout',
        'scrapy',
        'scrybot',
        'semrushbot-ocob',
        'semrushbot-swa',
        'shap-user',
        'shapbot',
        'sidetrade-indexer-bot',
        'sofya-user',
        'sofyabot',
        'sunrisetranscriptionreach',
        'tavilybot',
        'terra-cotta',
        'terracotta',
        'thinkbot',
        'tiktokspider',
        'timpibot',
        'tongyibot',
        'trae',
        'twinagent',
        'useai',
        'velenpublicwebcrawler',
        'wardbot',
        'webzio-extended',
        'wpbot',
        'wrtnbot',
        'xai-grok',
        'yak',
        'yandexadditional',
        'yandexadditionalbot',
        'yibot',
        'yiyanbot',
        'youbot',
        'zanistabot',
    ];

    public function __construct(
        protected HttpFactory $http,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = microtime(true);

        /** @var Response $response */
        $response = $next($request);

        if (! config('matomo-ai-bot-tracking.enabled')) {
            return $response;
        }

        if (! $this->shouldTrack($request)) {
            return $response;
        }

        try {
            $mode = config('matomo-ai-bot-tracking.mode', 'sync');
            $trackingUrl = $this->trackingUrl();
            $payload = $this->payload($request, $response, $startedAt);
            $context = $this->trackingContext($request, $response);
            $tracker = new MatomoTracker($this->http);

            switch ($mode) {
                case 'sync':
                    $tracker->send($trackingUrl, $payload, $context);
                    break;

                case 'queue':
                    // Preserve the request time even when the worker sends it later.
                    $payload['cdt'] = gmdate('Y-m-d H:i:s', (int) $startedAt);

                    $job = (new TrackAIBotRequest($trackingUrl, $payload, $context))
                        ->onConnection(config('matomo-ai-bot-tracking.queue_connection'))
                        ->onQueue(config('matomo-ai-bot-tracking.queue'));

                    app(Dispatcher::class)->dispatch($job);
                    break;

                case 'defer':
                    defer(static fn () => $tracker->send($trackingUrl, $payload, $context))->always();
                    break;

                default:
                    throw new InvalidArgumentException('Matomo tracking mode must be sync, queue, or defer.');
            }
        } catch (Throwable $exception) {
            $this->reportTrackingFailure($request, $response, $exception);
        }

        return $response;
    }

    protected function shouldTrack(Request $request): bool
    {
        if (! $request->isMethod('GET')) {
            return false;
        }

        $userAgent = $request->userAgent();

        if (! $userAgent) {
            return false;
        }

        if ($request->expectsJson()) {
            return false;
        }

        if ($request->is('livewire/*', '_debugbar/*', 'telescope*')) {
            return false;
        }

        if (! $this->isAiBot($userAgent)) {
            return false;
        }

        return true;
    }

    protected function payload(Request $request, Response $response, float $startedAt): array
    {
        $fullUrl = $request->fullUrl();
        $userAgent = (string) $request->userAgent();
        $serverTimeMs = (int) round((microtime(true) - $startedAt) * 1000);

        return [
            'idsite' => config('matomo-ai-bot-tracking.site_id'),
            'rec' => 1,
            'recMode' => 1,
            'url' => $fullUrl,
            'http_status' => $response->getStatusCode(),
            'bw_bytes' => strlen($response->getContent() ?: ''),
            'pf_srv' => max($serverTimeMs, 0),
            'ua' => $userAgent,
            'source' => config('matomo-ai-bot-tracking.source', 'laravel'),
        ];
    }

    protected function trackingUrl(): string
    {
        return rtrim((string) config('matomo-ai-bot-tracking.tracking_url'), '/').'/matomo.php';
    }

    protected function trackingContext(Request $request, Response $response): array
    {
        return [
            'request_method' => $request->method(),
            'request_url' => $request->fullUrl(),
            'user_agent' => $request->userAgent(),
            'ip' => $request->ip(),
            'response_status' => $response->getStatusCode(),
            'matomo_tracking_url' => config('matomo-ai-bot-tracking.tracking_url'),
            'matomo_site_id' => config('matomo-ai-bot-tracking.site_id'),
        ];
    }

    protected function reportTrackingFailure(Request $request, Response $response, Throwable $exception, array $context = []): void
    {
        (new MatomoTracker($this->http))->reportFailure(
            $exception,
            array_merge($this->trackingContext($request, $response), $context),
        );
    }

    protected function isAiBot(string $userAgent): bool
    {
        $userAgent = strtolower($userAgent);

        foreach (self::AI_BOT_USER_AGENT_NEEDLES as $needle) {
            if (str_contains($userAgent, $needle)) {
                return true;
            }
        }

        return false;
    }
}
