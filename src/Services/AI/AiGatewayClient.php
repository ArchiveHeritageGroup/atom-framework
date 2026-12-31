<?php

declare(strict_types=1);

namespace AtomFramework\Services\AI;

use AtomFramework\Services\HttpClientService;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * AI Gateway Client - canonical, fleet-compliant entry point for AI calls.
 *
 * Every application AI call (embeddings, chat/RAG generation, model probes)
 * MUST route through the AHG AI gateway at https://ai.theahg.co.za/ai/v1/...
 * - never directly to a GPU node's inference port. The gateway enforces the
 * API key + `gateway` scope + per-key quota, logs every call for metering, and
 * does DB-driven node selection / failover. See the host-wide gateway rule.
 *
 * This client deliberately rides the gateway's Ollama passthrough
 * (`/ai/v1/ollama/...`), which is the live, KM-proven surface:
 *   - embeddings : POST /ai/v1/ollama/api/embeddings   {"model","prompt"}
 *   - chat       : POST /ai/v1/ollama/api/chat          {"model","messages",...}
 *   - generate   : POST /ai/v1/ollama/api/generate      {"model","prompt",...}
 *   - health     : GET  /ai/v1/health
 *
 * It uses HttpClientService, whose SSRF guard blocks private IPs - so a
 * misconfiguration pointing back at a node IP (192.168.x) fails closed rather
 * than silently bypassing the gateway.
 *
 * Configuration (ahg_ai_settings, feature='gateway'), with safe fallbacks to
 * the existing feature='general' api_key so it works the moment a gateway key
 * is provisioned, without a schema change:
 *   base_url         default https://ai.theahg.co.za/ai/v1
 *   api_key          (falls back to feature='general' api_key)
 *   timeout          default 120 (seconds)
 *   embedding_model  default nomic-embed-text
 *   chat_model       default qwen3:14b
 *
 * @author The Archive and Heritage Group
 */
class AiGatewayClient
{
    public const DEFAULT_BASE_URL = 'https://ai.theahg.co.za/ai/v1';
    public const DEFAULT_EMBEDDING_MODEL = 'nomic-embed-text';
    public const DEFAULT_CHAT_MODEL = 'qwen3:14b';

    private string $baseUrl;
    private string $apiKey;
    private int $timeout;
    private string $embeddingModel;
    private string $chatModel;

    public function __construct(array $config = [])
    {
        // The AHG-hosted gateway unless the site sets its own base_url (Admin >
        // AI settings, feature "gateway"). Nothing is sent anywhere without an
        // API key. A site whose records must stay local sets base_url to its own
        // gateway or proxy.
        $this->baseUrl = rtrim((string) (($config['base_url'] ?? '') ?: self::DEFAULT_BASE_URL), '/');
        $this->apiKey = (string) ($config['api_key'] ?? '');
        $this->timeout = (int) ($config['timeout'] ?? 120);
        $this->embeddingModel = (string) ($config['embedding_model'] ?? self::DEFAULT_EMBEDDING_MODEL);
        $this->chatModel = (string) ($config['chat_model'] ?? self::DEFAULT_CHAT_MODEL);
    }

    /**
     * Build a client from ahg_ai_settings. feature='gateway' is authoritative;
     * api_key falls back to feature='general' (the existing key location) so the
     * client is usable the moment any gateway-scoped key is configured.
     */
    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    public static function fromSettings(): self
    {
        $config = [];

        try {
            $rows = DB::table('ahg_ai_settings')
                ->where('feature', 'gateway')
                ->get();
            foreach ($rows as $row) {
                $config[$row->setting_key] = $row->setting_value;
            }
        } catch (\Throwable $e) {
            // Table/feature may not exist yet; defaults below still apply.
        }

        if (empty($config['api_key'])) {
            try {
                $general = DB::table('ahg_ai_settings')
                    ->where('feature', 'general')
                    ->where('setting_key', 'api_key')
                    ->value('setting_value');
                if (!empty($general)) {
                    $config['api_key'] = $general;
                }
            } catch (\Throwable $e) {
                // ignore - leaves api_key empty, isConfigured() will be false.
            }
        }

        // The AI Services settings page (ahg_ner_settings: api_url, api_key) is
        // where most sites entered their gateway URL and key, so it is the last
        // fallback for both (#242). Without it, moving the NER, summary and HTR
        // calls onto this client would have broken every such site.
        if (empty($config['api_key']) || empty($config['base_url'])) {
            try {
                $ner = DB::table('ahg_ner_settings')->whereIn('setting_key', ['api_url', 'api_key'])->pluck('setting_value', 'setting_key')->all();
                if (empty($config['api_key']) && !empty($ner['api_key'])) {
                    $config['api_key'] = $ner['api_key'];
                }
                if (empty($config['base_url']) && !empty($ner['api_url'])) {
                    $config['base_url'] = $ner['api_url'];
                }
            } catch (\Throwable $e) {
                // no AI Services settings on this site
            }
        }

        return new self($config);
    }

    /**
     * Call one of the gateway's own AI services (#242): /ner/extract,
     * /summarize, /htr, /translate and the like. POSTs $body as JSON, or GETs
     * when $body is null. Never throws.
     *
     * @return array{status:int, data:?array, error:?string}
     */
    public function service(string $path, ?array $body = null, ?int $timeout = null): array
    {
        if (!$this->isConfigured()) {
            return ['status' => 0, 'data' => null, 'error' => 'AI gateway API key not configured'];
        }
        $timeout = $timeout ?: $this->timeout;
        try {
            $url = $this->baseUrl.'/'.ltrim($path, '/');
            $opts = ['timeout' => $timeout, 'trustedHost' => $this->trustedHost()];
            $res = null === $body
                ? HttpClientService::get($url, $this->authHeaders(), $opts)
                : HttpClientService::post($url, json_encode($body), $this->authHeaders(['Content-Type' => 'application/json']), $opts);
        } catch (\Throwable $e) {
            return ['status' => 0, 'data' => null, 'error' => 'AI gateway request failed: '.$e->getMessage()];
        }

        return $this->serviceResult((int) ($res['status'] ?? 0), (string) ($res['body'] ?? ''), (string) ($res['error'] ?? ''));
    }

    /**
     * Upload a file to a gateway AI service as multipart form data (#242), e.g.
     * /ner/extract-pdf. Only to this client's own base URL. Never throws.
     *
     * @param array<string,scalar> $fields extra form fields
     *
     * @return array{status:int, data:?array, error:?string}
     */
    public function serviceFile(string $path, string $filePath, string $field = 'file', array $fields = [], ?int $timeout = null): array
    {
        if (!$this->isConfigured()) {
            return ['status' => 0, 'data' => null, 'error' => 'AI gateway API key not configured'];
        }
        if (!is_file($filePath) || !is_readable($filePath)) {
            return ['status' => 0, 'data' => null, 'error' => 'File not readable'];
        }
        $ch = curl_init($this->baseUrl.'/'.ltrim($path, '/'));
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => [$field => new \CURLFile($filePath, function_exists('mime_content_type') ? (string) mime_content_type($filePath) : '', basename($filePath))] + $fields,
            CURLOPT_HTTPHEADER => ['X-API-Key: '.$this->apiKey],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout ?: $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        ]);
        $started = microtime(true);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        // Multipart upload cannot go through HttpClientService; still recorded in the outbound log (#294).
        \AtomFramework\Services\OutboundPolicy::log('POST', $this->baseUrl.'/'.ltrim($path, '/'), ['decision' => 'allowed', 'reason' => 'AI gateway file upload'], [], null, $status, $error ?: null, (int) round((microtime(true) - $started) * 1000));

        return $this->serviceResult($status, false === $body ? '' : (string) $body, $error);
    }

    /** @return array{status:int, data:?array, error:?string} */
    private function serviceResult(int $status, string $body, string $transportError): array
    {
        if ('' !== $transportError && 0 === $status) {
            return ['status' => 0, 'data' => null, 'error' => 'AI gateway request failed: '.$transportError];
        }
        $data = '' === $body ? null : json_decode($body, true);
        $data = is_array($data) ? $data : null;
        if (200 !== $status) {
            return ['status' => $status, 'data' => $data, 'error' => 'AI gateway returned HTTP '.$status];
        }
        if (null === $data) {
            return ['status' => $status, 'data' => null, 'error' => 'AI gateway returned an invalid response'];
        }

        return ['status' => $status, 'data' => $data, 'error' => null];
    }

    /**
     * True when an API key is present. Callers should check this and fall back
     * to their legacy path (or degrade gracefully) when the gateway key has not
     * been provisioned yet.
     */
    public function isConfigured(): bool
    {
        return $this->apiKey !== '';
    }

    public function getEmbeddingModel(): string
    {
        return $this->embeddingModel;
    }

    public function getChatModel(): string
    {
        return $this->chatModel;
    }

    /**
     * Liveness probe. GET /ai/v1/health (no auth required upstream).
     */
    public function isAvailable(): bool
    {
        try {
            $res = HttpClientService::get(
                $this->baseUrl . '/health',
                $this->authHeaders(),
                ['timeout' => 5, 'connectTimeout' => 3, 'trustedHost' => $this->trustedHost()]
            );

            return ($res['status'] ?? 0) === 200;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Generate an embedding vector for a single piece of text.
     *
     * @param int|null $timeout Seconds to wait; web requests pass a short limit.
     *
     * @return float[]|null The embedding vector, or null on failure / no key.
     */
    public function embed(string $text, ?string $model = null, ?int $timeout = null): ?array
    {
        $text = trim($text);
        if ($text === '' || !$this->isConfigured()) {
            return null;
        }

        $payload = json_encode([
            'model' => $model ?: $this->embeddingModel,
            'prompt' => $text,
        ]);

        $data = $this->postJson('/ollama/api/embeddings', $payload, $timeout ?? $this->timeout);
        if ($data === null) {
            return null;
        }

        // Ollama /api/embeddings → {"embedding":[...]}.
        $vec = $data['embedding'] ?? null;
        if (is_array($vec) && $vec !== []) {
            return array_map('floatval', $vec);
        }

        // Newer /api/embed shape → {"embeddings":[[...]]}; tolerate it.
        if (isset($data['embeddings'][0]) && is_array($data['embeddings'][0])) {
            return array_map('floatval', $data['embeddings'][0]);
        }

        return null;
    }

    /**
     * Embed several texts. Ollama's embeddings endpoint is single-input, so
     * this loops; a null entry marks a failed item (callers can filter).
     *
     * @param string[] $texts
     * @return array<int, float[]|null>
     */
    public function embedBatch(array $texts, ?string $model = null): array
    {
        $out = [];
        foreach ($texts as $i => $text) {
            $out[$i] = $this->embed((string) $text, $model);
        }

        return $out;
    }

    /**
     * Chat / RAG completion via the gateway's Ollama passthrough.
     *
     * @param array $messages [['role'=>'system','content'=>'...'], ['role'=>'user','content'=>'...']]
     * @param array $options   model, temperature, max_tokens (num_predict), num_ctx, timeout
     * @return array{success:bool, text:string, model:string, error:?string, raw:?array}
     */
    public function chat(array $messages, array $options = []): array
    {
        if (!$this->isConfigured()) {
            return $this->chatError('AI gateway API key not configured');
        }

        $ollamaOptions = [];
        if (isset($options['temperature'])) {
            $ollamaOptions['temperature'] = (float) $options['temperature'];
        }
        if (isset($options['max_tokens'])) {
            $ollamaOptions['num_predict'] = (int) $options['max_tokens'];
        }
        if (isset($options['num_ctx'])) {
            $ollamaOptions['num_ctx'] = (int) $options['num_ctx'];
        }

        $body = [
            'model' => $options['model'] ?? $this->chatModel,
            'messages' => array_values($messages),
            'stream' => false,
        ];
        if ($ollamaOptions !== []) {
            $body['options'] = $ollamaOptions;
        }
        // Reasoning models (qwen3) otherwise spend num_predict on a hidden
        // thinking pass and can return an empty answer.
        if (isset($options['think'])) {
            $body['think'] = (bool) $options['think'];
        }

        $timeout = (int) ($options['timeout'] ?? $this->timeout);
        $data = $this->postJson('/ollama/api/chat', json_encode($body), $timeout);
        if ($data === null) {
            return $this->chatError('AI gateway request failed or returned invalid JSON');
        }

        // Ollama /api/chat → {"message":{"role":"assistant","content":"..."},...}
        $text = $data['message']['content'] ?? '';

        return [
            'success' => $text !== '',
            'text' => (string) $text,
            'model' => (string) ($data['model'] ?? ($body['model'])),
            'error' => $text === '' ? 'Empty response from model' : null,
            'raw' => $data,
        ];
    }

    /**
     * Single-prompt generation convenience over chat().
     */
    public function generate(string $prompt, ?string $system = null, array $options = []): array
    {
        $messages = [];
        if ($system !== null && $system !== '') {
            $messages[] = ['role' => 'system', 'content' => $system];
        }
        $messages[] = ['role' => 'user', 'content' => $prompt];

        return $this->chat($messages, $options);
    }

    /**
     * Vision generation via the gateway's Ollama passthrough - POST
     * /ai/v1/ollama/api/generate with base64 image(s). Native Ollama "generate"
     * shape; returns the same contract as chat().
     *
     * @param string[] $base64Images raw base64 (no "data:" prefix)
     * @param array     $options       temperature, seed, num_predict (→ max_tokens), timeout
     * @return array{success:bool, text:string, model:string, error:?string, raw:?array}
     */
    public function visionGenerate(string $prompt, array $base64Images, ?string $model = null, array $options = []): array
    {
        if (!$this->isConfigured()) {
            return $this->chatError('AI gateway API key not configured');
        }

        $ollamaOptions = [];
        if (isset($options['temperature'])) {
            $ollamaOptions['temperature'] = (float) $options['temperature'];
        }
        if (isset($options['seed'])) {
            $ollamaOptions['seed'] = (int) $options['seed'];
        }
        if (isset($options['num_predict'])) {
            $ollamaOptions['num_predict'] = (int) $options['num_predict'];
        }

        $body = [
            'model' => $model ?: $this->chatModel,
            'prompt' => $prompt,
            'images' => array_values($base64Images),
            'stream' => false,
        ];
        if ($ollamaOptions !== []) {
            $body['options'] = $ollamaOptions;
        }

        $timeout = (int) ($options['timeout'] ?? $this->timeout);
        $data = $this->postJson('/ollama/api/generate', json_encode($body), $timeout);
        if ($data === null) {
            return $this->chatError('AI gateway request failed or returned invalid JSON');
        }

        // Ollama /api/generate → {"response":"...","model":"..."}.
        $text = $data['response'] ?? '';

        return [
            'success' => $text !== '',
            'text' => (string) $text,
            'model' => (string) ($data['model'] ?? $body['model']),
            'error' => $text === '' ? 'Empty response from model' : null,
            'raw' => $data,
        ];
    }

    /**
     * Speech for a text (POST /ai/v1/tts, the gateway's neural voice). Returns the
     * audio bytes (WAV), or null when there is no key, the gateway fails or the
     * answer is not audio, so the caller can fall back to the browser's voice.
     */
    public function tts(string $text, ?string $voice = null, int $timeout = 60): ?string
    {
        $text = mb_substr(trim($text), 0, 2000);
        if ($text === '' || !$this->isConfigured()) {
            return null;
        }
        try {
            $res = HttpClientService::post(
                $this->baseUrl . '/tts',
                json_encode(array_filter(['text' => $text, 'voice' => $voice], static fn ($v) => null !== $v && '' !== $v)),
                $this->authHeaders(['Content-Type' => 'application/json']),
                ['timeout' => $timeout, 'trustedHost' => $this->trustedHost()]
            );
        } catch (\Throwable $e) {
            return null;
        }
        $body = (string) ($res['body'] ?? '');
        // 44 bytes is a bare WAV header; a JSON error body does not start with RIFF.
        if (200 !== ($res['status'] ?? 0) || strlen($body) <= 44 || 0 !== strncmp($body, 'RIFF', 4)) {
            return null;
        }

        return $body;
    }

    // =========================================================================
    // Worker routes (translation) - gateway /ai/v1/* with the same X-API-Key
    // =========================================================================

    /**
     * Translate text via the gateway's worker route (POST /ai/v1/translate).
     *
     * @return array<string,mixed>|null Decoded response (worker shape:
     *   {success, translated, error}), or null on failure / no key.
     */
    public function translate(string $text, string $sourceLang, string $targetLang, ?int $maxLength = null): ?array
    {
        if (trim($text) === '' || !$this->isConfigured()) {
            return null;
        }

        $payload = ['text' => $text, 'source' => $sourceLang, 'target' => $targetLang];
        if ($maxLength !== null) {
            $payload['max_length'] = $maxLength;
        }

        return $this->postJson('/translate', json_encode($payload), $this->timeout);
    }

    /**
     * List supported translation languages (GET /ai/v1/translate/languages).
     *
     * @return array<string,mixed>|null Decoded response, or null on failure / no key.
     */
    public function translateLanguages(): ?array
    {
        if (!$this->isConfigured()) {
            return null;
        }

        try {
            $res = HttpClientService::get(
                $this->baseUrl . '/translate/languages',
                $this->authHeaders(),
                ['timeout' => 10, 'connectTimeout' => 5, 'trustedHost' => $this->trustedHost()]
            );
        } catch (\Throwable $e) {
            return null;
        }

        if (($res['status'] ?? 0) !== 200 || empty($res['body'])) {
            return null;
        }

        $data = json_decode($res['body'], true);

        return is_array($data) ? $data : null;
    }

    // =========================================================================
    // Internals
    // =========================================================================

    /**
     * The gateway is an administrator-configured service, not a user-supplied
     * URL, so its own host is exempt from HttpClientService's private-IP guard.
     * This host pins ai.theahg.co.za to 127.0.0.1 in /etc/hosts (2026-08-24),
     * and without the exemption every gateway call was refused. Only this
     * exact host is trusted; a redirect elsewhere is checked in full.
     */
    private function trustedHost(): string
    {
        return (string) parse_url($this->baseUrl, PHP_URL_HOST);
    }

    /**
     * @return array<string,mixed>|null Decoded JSON object, or null on any failure.
     */
    private function postJson(string $path, string $body, int $timeout): ?array
    {
        try {
            $res = HttpClientService::post(
                $this->baseUrl . $path,
                $body,
                $this->authHeaders(['Content-Type' => 'application/json']),
                ['timeout' => $timeout, 'trustedHost' => $this->trustedHost()]
            );
        } catch (\Throwable $e) {
            return null;
        }

        if (($res['status'] ?? 0) !== 200 || empty($res['body'])) {
            return null;
        }

        $data = json_decode($res['body'], true);

        return is_array($data) ? $data : null;
    }

    /**
     * @param array<string,string> $extra
     * @return array<string,string>
     */
    private function authHeaders(array $extra = []): array
    {
        $headers = ['X-API-Key' => $this->apiKey];

        return array_merge($headers, $extra);
    }

    private function chatError(string $message): array
    {
        return [
            'success' => false,
            'text' => '',
            'model' => $this->chatModel,
            'error' => $message,
            'raw' => null,
        ];
    }
}
