<?php

namespace App\Services;

use App\Exceptions\WahaApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Semua komunikasi HTTP ke WAHA (WhatsApp HTTP API) self-hosted.
 * API key tidak pernah dikirim ke browser — hanya digunakan server-side di sini.
 */
class WahaApiService
{
    // Status session yang dikembalikan WAHA
    public const STATUS_STOPPED    = 'STOPPED';
    public const STATUS_STARTING   = 'STARTING';
    public const STATUS_SCAN_QR    = 'SCAN_QR_CODE';
    public const STATUS_WORKING    = 'WORKING';
    public const STATUS_FAILED     = 'FAILED';

    private string $baseUrl;
    private string $apiKey;
    private string $session;
    private int    $timeout;

    public function __construct()
    {
        $this->baseUrl = (string) config('services.waha.base_url', 'http://127.0.0.1:3000');
        $this->apiKey  = (string) config('services.waha.api_key', '');
        $this->session = (string) config('services.waha.session', '33homestay');
        $this->timeout = (int)    config('services.waha.timeout', 15);
    }

    // -------------------------------------------------------------------------
    // Session management
    // -------------------------------------------------------------------------

    /**
     * Ambil data session. Return null jika session belum ada (404).
     *
     * @return array<string,mixed>|null
     */
    public function getSession(): ?array
    {
        $response = $this->get("/api/sessions/{$this->session}");

        if ($response === null) {
            return null;
        }

        if ($response->status() === 404) {
            return null;
        }

        if (!$response->successful()) {
            Log::warning('WAHA: getSession gagal.', [
                'http_status' => $response->status(),
            ]);
            throw new WahaApiException('WAHA gagal membaca status session.');
        }

        $session = $response->json();

        if (!is_array($session)) {
            throw new WahaApiException('WAHA mengembalikan status session yang tidak valid.');
        }

        return $session;
    }

    /**
     * Buat session baru dengan konfigurasi webhook ke Laravel.
     * Jika session sudah ada, WAHA mengembalikan 409 — kita tangani dengan idempoten.
     *
     * @return array<string,mixed>|null
     */
    public function createSession(string $webhookUrl): ?array
    {
        $payload = [
            'name'   => $this->session,
            'config' => [],
        ];

        if ($webhookUrl !== '') {
            $payload['config']['webhooks'] = [$this->webhookConfiguration($webhookUrl)];
        }

        $response = $this->post('/api/sessions', $payload);

        if ($response === null) {
            return null;
        }

        // 409 = session sudah ada — bukan error, kembalikan null sebagai sinyal "sudah ada"
        if ($response->status() === 409) {
            Log::info('WAHA: Session sudah ada, lewati pembuatan.');
            return ['already_exists' => true];
        }

        if (!$response->successful()) {
            Log::warning('WAHA: createSession gagal.', [
                'http_status' => $response->status(),
            ]);
            return null;
        }

        $session = $response->json();

        if (!is_array($session)) {
            Log::warning('WAHA: createSession mengembalikan response tidak valid.');
            return null;
        }

        return $session;
    }

    /**
     * Update the existing session in place when its Laravel webhook is missing or outdated.
     *
     * @param array<string, mixed> $session
     * @return array<string, mixed>|null
     */
    public function configureSessionWebhook(array $session, string $webhookUrl): ?array
    {
        $config = $session['config'] ?? null;

        if (!is_array($config)) {
            Log::warning('WAHA: konfigurasi session tidak tersedia untuk webhook.');
            return null;
        }

        $webhooks = is_array($config['webhooks'] ?? null) ? $config['webhooks'] : [];
        $expected = $this->webhookConfiguration($webhookUrl);

        if ($this->hasWebhookConfiguration($session, $webhookUrl)) {
            return $session;
        }

        $config['webhooks'] = array_values(array_filter(
            $webhooks,
            static fn (mixed $webhook): bool => !is_array($webhook)
                || parse_url((string) ($webhook['url'] ?? ''), PHP_URL_PATH) !== '/webhooks/waha'
        ));
        $config['webhooks'][] = $expected;

        $response = $this->put("/api/sessions/{$this->session}", [
            'name'   => $this->session,
            'config' => $config,
        ]);

        if ($response === null || !$response->successful()) {
            Log::warning('WAHA: update konfigurasi webhook gagal.', [
                'http_status' => $response?->status(),
            ]);
            return null;
        }

        $updated = $response->json();

        return is_array($updated) ? $updated : $this->getSession();
    }

    /**
     * @param array<string, mixed> $session
     */
    public function hasWebhookConfiguration(array $session, string $webhookUrl): bool
    {
        $expected = $this->webhookConfiguration($webhookUrl);
        $webhooks = $session['config']['webhooks'] ?? [];

        if (!is_array($webhooks)) {
            return false;
        }

        foreach ($webhooks as $webhook) {
            if (
                is_array($webhook)
                && ($webhook['url'] ?? null) === $webhookUrl
                && ($webhook['events'] ?? null) === $expected['events']
                && ($webhook['hmac']['key'] ?? null) === $expected['hmac']['key']
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Start session (idempotent — aman dipanggil meskipun sudah running).
     */
    public function startSession(): bool
    {
        $response = $this->post("/api/sessions/{$this->session}/start", []);

        if ($response === null) {
            return false;
        }

        if (!$response->successful()) {
            Log::warning('WAHA: startSession gagal.', [
                'http_status' => $response->status(),
            ]);
            return false;
        }

        return true;
    }

    /**
     * Stop session (tidak logout, tidak hapus data).
     */
    public function stopSession(): bool
    {
        $response = $this->post("/api/sessions/{$this->session}/stop", []);

        if ($response === null) {
            return false;
        }

        return $response->successful();
    }

    /**
     * Logout session (hapus auth, session config tetap ada).
     */
    public function logoutSession(): bool
    {
        $response = $this->post("/api/sessions/{$this->session}/logout", []);

        if ($response === null) {
            return false;
        }

        return $response->successful();
    }

    // -------------------------------------------------------------------------
    // QR Code
    // -------------------------------------------------------------------------

    /**
     * Ambil QR code dalam format base64 PNG.
     * Return null jika QR belum tersedia atau session tidak dalam status SCAN_QR_CODE.
     *
     * @return array{mimetype:string,data:string}|null
     */
    public function getQrBase64(): ?array
    {
        // Endpoint: GET /api/{session}/auth/qr?format=image
        // Header Accept: application/json → response berisi {mimetype, data}
        $url = "{$this->baseUrl}/api/{$this->session}/auth/qr?format=image";

        try {
            $response = Http::withHeaders([
                'X-Api-Key' => $this->apiKey,
                'Accept'    => 'application/json',
            ])
                ->timeout($this->timeout)
                ->get($url);
        } catch (ConnectionException $e) {
            Log::error('WAHA: getQrBase64 koneksi gagal.', [
                'error_type' => class_basename($e),
            ]);
            throw new WahaApiException('WAHA tidak dapat dijangkau saat mengambil QR.', 0, $e);
        }

        if (!$response->successful()) {
            if (in_array($response->status(), [404, 422], true)) {
                return null;
            }

            Log::info('WAHA: getQrBase64 tidak tersedia.', [
                'http_status' => $response->status(),
            ]);
            throw new WahaApiException('WAHA gagal mengambil QR Code.');
        }

        $json = $response->json();

        if (
            !is_array($json) ||
            !is_string($json['data'] ?? null) ||
            $json['data'] === ''
        ) {
            return null;
        }

        return [
            'mimetype' => $json['mimetype'] ?? 'image/png',
            'data'     => $json['data'],
        ];
    }

    // -------------------------------------------------------------------------
    // Me / info akun
    // -------------------------------------------------------------------------

    /**
     * Ambil informasi akun WhatsApp yang terhubung ke session.
     * Return null jika session belum WORKING.
     *
     * @return array<string,mixed>|null
     */
    public function getMe(): ?array
    {
        $response = $this->get("/api/sessions/{$this->session}/me");

        if ($response === null || !$response->successful()) {
            return null;
        }

        $data = $response->json();

        // WAHA mengembalikan null (literal) jika session belum authenticated
        if (!is_array($data)) {
            return null;
        }

        return $data;
    }

    // -------------------------------------------------------------------------
    // Helper: nama session yang dikonfigurasi
    // -------------------------------------------------------------------------

    public function sessionName(): string
    {
        return $this->session;
    }

    /**
     * @return array<string, mixed>
     */
    private function webhookConfiguration(string $webhookUrl): array
    {
        return [
            'url'    => $webhookUrl,
            'events' => ['message', 'message.any', 'session.status'],
            'hmac'   => ['key' => (string) config('services.waha.webhook_secret', '')],
            'retries' => [
                'policy'       => 'constant',
                'delaySeconds' => 2,
                'attempts'     => 15,
            ],
        ];
    }

    // -------------------------------------------------------------------------
    // Kirim pesan teks via WAHA
    // -------------------------------------------------------------------------

    /**
     * Kirim pesan teks ke nomor WhatsApp.
     *
     * @param  string  $chatId  Phone number or WAHA chat ID, including @lid
     * @return string|null  Message ID dari WAHA, atau null jika gagal.
     */
    public function sendText(string $chatId, string $text): ?string
    {
        $chatId = $this->resolveChatId($chatId);
        $response = $this->post("/api/sendText", [
            'session'   => $this->session,
            'chatId'    => $chatId,
            'text'      => $text,
        ], true);

        if ($response === null) {
            throw new WahaApiException(
                'WAHA did not confirm the sendText request.',
                0,
                null,
                null,
                null,
                false,
                true
            );
        }

        if (!$response->successful()) {
            $reason = $this->safeResponseReason($response);
            $status = $response->status();
            $safeToRetry = (
                $status >= 400
                && $status < 500
                && !in_array($status, [408, 425], true)
            ) || $reason === 'No LID for user';

            Log::warning('WAHA: sendText rejected.', [
                'http_status' => $status,
                'response_reason' => $reason,
                'chat_id_domain' => $this->chatIdDomain($chatId),
                'safe_to_retry' => $safeToRetry,
            ]);

            throw new WahaApiException(
                'WAHA rejected the sendText request.',
                0,
                null,
                $status,
                $reason,
                $safeToRetry
            );
        }

        $json = $response->json();
        $id   = $json['id'] ?? ($json['key']['id'] ?? null);

        if (is_string($id) && $id !== '') {
            return $id;
        }

        Log::warning('WAHA: sendText accepted without a message ID.', [
            'http_status' => $response->status(),
            'chat_id_domain' => $this->chatIdDomain($chatId),
        ]);

        throw new WahaApiException(
            'WAHA accepted sendText but returned no message ID.',
            0,
            null,
            $response->status(),
            null,
            false,
            true
        );
    }

    public function resolveChatId(string $recipient): string
    {
        $chatId = self::normalizeChatId($recipient);
        if ($chatId !== null) {
            return $chatId;
        }

        $digits = preg_replace('/\D+/', '', trim($recipient)) ?? '';
        if ($digits === '') {
            throw new WahaApiException('Identitas penerima WAHA tidak valid.');
        }

        $lidResponse = $this->get(
            '/api/'.rawurlencode($this->session).'/lids/'.rawurlencode($digits),
            [],
            '/api/{session}/lids/{lid}'
        );
        $lidData = $lidResponse?->successful() ? $lidResponse->json() : null;
        $lid = is_array($lidData) && is_string($lidData['lid'] ?? null)
            ? self::normalizeChatId($lidData['lid'])
            : null;

        if (
            $lid !== null
            && str_ends_with($lid, '@lid')
            && str_starts_with($lid, $digits.'@')
        ) {
            return $lid;
        }

        $phoneResponse = $this->get(
            '/api/'.rawurlencode($this->session).'/lids/pn/'.rawurlencode($digits),
            [],
            '/api/{session}/lids/pn/{phoneNumber}'
        );
        $phoneData = $phoneResponse?->successful() ? $phoneResponse->json() : null;
        $phoneChatId = is_array($phoneData) && is_string($phoneData['pn'] ?? null)
            ? self::normalizeChatId($phoneData['pn'])
            : null;

        if (
            $phoneChatId !== null
            && str_ends_with($phoneChatId, '@c.us')
            && str_starts_with($phoneChatId, $digits.'@')
        ) {
            $mappedLid = is_array($phoneData) && is_string($phoneData['lid'] ?? null)
                ? self::normalizeChatId($phoneData['lid'])
                : null;

            return $mappedLid !== null && str_ends_with($mappedLid, '@lid')
                ? $mappedLid
                : $phoneChatId;
        }

        $contactResponse = $this->get('/api/contacts/check-exists', [
            'phone' => $digits,
            'session' => $this->session,
        ]);
        $contactData = $contactResponse?->successful() ? $contactResponse->json() : null;
        $resolved = is_array($contactData) && ($contactData['numberExists'] ?? false) === true
            && is_string($contactData['chatId'] ?? null)
                ? self::normalizeChatId($contactData['chatId'])
                : null;

        if ($resolved !== null) {
            return $resolved;
        }

        Log::warning('WAHA: ID chat penerima tidak dapat di-resolve.', [
            'http_status' => $contactResponse?->status(),
        ]);

        throw new WahaApiException(
            'WAHA could not resolve a valid recipient chat ID.',
            0,
            null,
            $contactResponse?->status(),
            null,
            true
        );
    }

    /**
     * Normalisasi ID WAHA yang sudah memiliki domain, termasuk LID.
     */
    public static function normalizeChatId(string $identifier): ?string
    {
        $identifier = trim($identifier);

        if (preg_match('/^\d+@(c\.us|lid|g\.us)$/D', $identifier) === 1) {
            return $identifier;
        }

        if (preg_match('/^(\d+)@s\.whatsapp\.net$/D', $identifier, $matches) === 1) {
            return $matches[1].'@c.us';
        }

        return null;
    }

    /**
     * Konversi nomor telepon format E.164 / digits ke chatId WAHA.
     */
    public static function toChatId(string $phone): string
    {
        $chatId = self::normalizeChatId($phone);
        if ($chatId !== null) {
            return $chatId;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? $phone;

        return $digits !== '' ? $digits.'@c.us' : '';
    }

    // -------------------------------------------------------------------------
    // HTTP helpers — semua request melalui sini, API key tidak bocor ke luar
    // -------------------------------------------------------------------------

    private function get(string $path, array $query = [], ?string $logPath = null): ?Response
    {
        $url = "{$this->baseUrl}{$path}";

        try {
            return Http::withHeaders(['X-Api-Key' => $this->apiKey])
                ->acceptJson()
                ->timeout($this->timeout)
                ->get($url, $query);
        } catch (ConnectionException $e) {
            Log::error('WAHA: HTTP GET gagal.', [
                'path'       => $logPath ?? $path,
                'error_type' => class_basename($e),
            ]);
            throw new WahaApiException('WAHA tidak dapat dijangkau.', 0, $e, null, null, true);
        }
    }

    private function safeResponseReason(Response $response): ?string
    {
        $payload = $response->json();
        $reason = is_array($payload)
            ? ($payload['message'] ?? $payload['error'] ?? null)
            : null;

        if (is_array($reason)) {
            $reason = $reason['message'] ?? null;
        }

        if (!is_string($reason)) {
            return null;
        }

        $reason = trim((string) preg_split('/[\r\n]+/', $reason, 2)[0]);
        $reason = preg_replace('/\b\d+@(c\.us|lid|g\.us|s\.whatsapp\.net)\b/i', '[chat-id]', $reason) ?? $reason;
        $reason = preg_replace('/\b\d{6,}\b/', '[number]', $reason) ?? $reason;
        $reason = preg_replace(
            '/\b(api[_ -]?key|authorization|token|secret)\b\s*[:=]\s*\S+/i',
            '$1=[redacted]',
            $reason
        ) ?? $reason;

        if ($this->apiKey !== '') {
            $reason = str_replace($this->apiKey, '[redacted]', $reason);
        }

        $reason = trim(substr($reason, 0, 160));

        return $reason !== '' ? $reason : null;
    }

    private function chatIdDomain(string $chatId): string
    {
        $separator = strrpos($chatId, '@');

        return $separator === false ? 'unknown' : substr($chatId, $separator + 1);
    }

    /**
     * @param array<string,mixed> $data
     */
    private function post(string $path, array $data, bool $deliveryOutcomeUnknownOnConnection = false): ?Response
    {
        $url = "{$this->baseUrl}{$path}";

        try {
            return Http::withHeaders(['X-Api-Key' => $this->apiKey])
                ->acceptJson()
                ->timeout($this->timeout)
                ->post($url, $data);
        } catch (ConnectionException $e) {
            Log::error('WAHA: HTTP POST gagal.', [
                'path'       => $path,
                'error_type' => class_basename($e),
            ]);

            if ($deliveryOutcomeUnknownOnConnection) {
                throw new WahaApiException(
                    'WAHA connection failed before sendText delivery could be confirmed.',
                    0,
                    $e,
                    null,
                    null,
                    false,
                    true
                );
            }

            return null;
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function put(string $path, array $data): ?Response
    {
        $url = "{$this->baseUrl}{$path}";

        try {
            return Http::withHeaders(['X-Api-Key' => $this->apiKey])
                ->acceptJson()
                ->timeout($this->timeout)
                ->put($url, $data);
        } catch (ConnectionException $e) {
            Log::error('WAHA: HTTP PUT gagal.', [
                'path'       => $path,
                'error_type' => class_basename($e),
            ]);
            return null;
        }
    }
}
