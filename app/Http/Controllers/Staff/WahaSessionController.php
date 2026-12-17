<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Exceptions\WahaApiException;
use App\Services\WahaApiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Semua endpoint WAHA session management dan QR Code.
 * Hanya dapat diakses oleh role pengelola (middleware diterapkan di routes).
 * API key WAHA tidak pernah dikirim ke browser.
 */
class WahaSessionController extends Controller
{
    public function __construct(private readonly WahaApiService $waha) {}

    // -------------------------------------------------------------------------
    // GET /pengelola/waha/status
    // Kembalikan status session saat ini tanpa side-effect.
    // -------------------------------------------------------------------------
    public function status(): JsonResponse
    {
        try {
            $session = $this->waha->getSession();
        } catch (WahaApiException $e) {
            Log::warning('WAHA: pemeriksaan status gagal.', [
                'error_type' => class_basename($e),
            ]);

            return $this->unavailable('Tidak dapat memeriksa status WAHA. Periksa koneksi layanan lalu coba lagi.');
        }

        if ($session === null) {
            return response()->json([
                'status'    => 'NOT_FOUND',
                'me'        => null,
                'connected' => false,
                'webhook_configured' => false,
            ]);
        }

        $rawStatus = $session['status'] ?? 'UNKNOWN';
        $me        = is_array($session['me'] ?? null) ? $session['me'] : null;

        return response()->json([
            'status'    => $rawStatus,
            'me'        => $me,
            'connected' => $rawStatus === WahaApiService::STATUS_WORKING,
            'webhook_configured' => $this->hasConfiguredWebhook($session),
            'qr_revision' => $rawStatus === WahaApiService::STATUS_SCAN_QR
                ? Cache::get('waha_qr_revision')
                : null,
        ]);
    }

    // -------------------------------------------------------------------------
    // POST /pengelola/waha/connect
    // Buat session jika belum ada, lalu start. Idempoten.
    // -------------------------------------------------------------------------
    public function connect(): JsonResponse
    {
        try {
            $webhookUrl = trim((string) config('services.waha.webhook_url', ''));
            $webhookSecret = (string) config('services.waha.webhook_secret', '');
            $webhookConfigured = $this->hasValidWebhookSettings($webhookUrl, $webhookSecret);

            if (!$webhookConfigured) {
                Log::warning('WAHA: pairing dilanjutkan tanpa konfigurasi webhook valid; sinkronisasi Inbox tidak tersedia.');
            }

            $session = $this->waha->getSession();

            if ($session === null) {
                $created = $this->waha->createSession($webhookConfigured ? $webhookUrl : '');

                if ($created === null) {
                    Log::error('WAHA: gagal membuat session saat connect.');

                    return $this->unavailable('Tidak dapat membuat session WAHA. Pastikan Docker WAHA berjalan.');
                }

                if (($created['already_exists'] ?? false) === true) {
                    $session = $this->waha->getSession();

                    if ($session === null) {
                        return $this->unavailable('Session WAHA belum tersedia. Coba periksa status kembali.');
                    }
                } else {
                    $session = $created;
                    Log::info('WAHA: Session baru dibuat.');
                }
            } elseif ($webhookConfigured) {
                $configured = $this->waha->configureSessionWebhook($session, $webhookUrl);

                if ($configured === null) {
                    Log::warning('WAHA: pairing dilanjutkan, tetapi konfigurasi webhook gagal diperbarui.');
                } else {
                    $session = $configured;
                }
            }

            $rawStatus = $session['status'] ?? 'UNKNOWN';

            if ($rawStatus === WahaApiService::STATUS_WORKING) {
                return $this->sessionResponse($session, $this->hasConfiguredWebhook($session));
            }

            if (in_array($rawStatus, [
                WahaApiService::STATUS_SCAN_QR,
                WahaApiService::STATUS_STARTING,
            ], true)) {
                return $this->sessionResponse($session, $this->hasConfiguredWebhook($session));
            }

            if (!$this->waha->startSession()) {
                return $this->unavailable('Session gagal dimulai. Periksa WAHA lalu coba lagi.');
            }

            $session = $this->waha->getSession();

            if ($session === null) {
                return $this->unavailable('Session belum merespons setelah dimulai. Periksa status kembali.');
            }

            return $this->sessionResponse($session, $this->hasConfiguredWebhook($session));
        } catch (WahaApiException $e) {
            Log::warning('WAHA: proses connect gagal.', [
                'error_type' => class_basename($e),
            ]);

            return $this->unavailable('Tidak dapat terhubung ke WAHA. Periksa koneksi layanan lalu coba lagi.');
        }
    }

    // -------------------------------------------------------------------------
    // GET /pengelola/waha/qr
    // Ambil QR code base64 dari WAHA, hanya valid saat status SCAN_QR_CODE.
    // -------------------------------------------------------------------------
    public function qr(): JsonResponse
    {
        try {
            $session   = $this->waha->getSession();
            $rawStatus = $session['status'] ?? 'UNKNOWN';

            if ($rawStatus === WahaApiService::STATUS_WORKING) {
                $me = is_array($session['me'] ?? null) ? $session['me'] : null;

                return $this->qrResponse([
                    'status'    => $rawStatus,
                    'connected' => true,
                    'me'        => $me,
                    'qr'        => null,
                    'qr_revision' => null,
                ]);
            }

            if ($session === null) {
                return $this->qrResponse([
                    'status'    => 'NOT_FOUND',
                    'connected' => false,
                    'me'        => null,
                    'qr'        => null,
                    'qr_revision' => null,
                    'message'   => 'Session belum dibuat. Klik Hubungkan terlebih dahulu.',
                ]);
            }

            if ($rawStatus !== WahaApiService::STATUS_SCAN_QR) {
                return $this->qrResponse([
                    'status'    => $rawStatus,
                    'connected' => false,
                    'me'        => null,
                    'qr'        => null,
                    'qr_revision' => null,
                    'message'   => match ($rawStatus) {
                        WahaApiService::STATUS_STARTING => 'Session sedang memulai, QR belum siap. Tunggu beberapa detik.',
                        WahaApiService::STATUS_STOPPED  => 'Session berhenti. Klik Hubungkan untuk memulai.',
                        WahaApiService::STATUS_FAILED   => 'Session terputus atau gagal. Klik Hubungkan untuk mencoba lagi.',
                        default                         => 'QR Code belum tersedia (status: ' . $rawStatus . ').',
                    },
                ]);
            }

            $qrRevision = Cache::get('waha_qr_revision');
            $revisionKey = is_string($qrRevision) && $qrRevision !== ''
                ? $qrRevision
                : 'initial';
            $cacheKey = 'waha_qr_data_'.hash('sha256', $this->waha->sessionName().':'.$revisionKey);
            $cachedQr = Cache::get($cacheKey);

            if (is_array($cachedQr) && array_key_exists('qr', $cachedQr)) {
                $qr = $cachedQr['qr'];
            } else {
                $qr = $this->waha->getQrBase64();
                Cache::put($cacheKey, ['qr' => $qr], now()->addMinutes(2));
            }

            if ($qr === null) {
                return $this->qrResponse([
                    'status'    => $rawStatus,
                    'connected' => false,
                    'me'        => null,
                    'qr'        => null,
                    'qr_revision' => $revisionKey,
                    'message'   => 'QR belum tersedia untuk revisi ini. Menunggu QR baru dari WAHA.',
                ]);
            }

            return $this->qrResponse([
                'status'    => $rawStatus,
                'connected' => false,
                'me'        => null,
                'qr'        => 'data:' . $qr['mimetype'] . ';base64,' . $qr['data'],
                'qr_revision' => $revisionKey,
            ]);
        } catch (WahaApiException $e) {
            Log::warning('WAHA: pengambilan QR gagal.', [
                'error_type' => class_basename($e),
            ]);

            return $this->unavailable('Tidak dapat mengambil QR dari WAHA. Coba lagi sebentar lagi.');
        }
    }

    // -------------------------------------------------------------------------
    // POST /pengelola/waha/disconnect
    // Logout = putus pairing, session config tetap ada di WAHA.
    // -------------------------------------------------------------------------
    public function disconnect(): JsonResponse
    {
        $ok = $this->waha->logoutSession();

        Log::info('WAHA: Session logout diminta.', ['ok' => $ok]);

        return response()->json([
            'ok'      => $ok,
            'message' => $ok
                ? 'WhatsApp berhasil diputus. Scan ulang QR untuk terhubung kembali.'
                : 'Gagal memutus koneksi. Pastikan WAHA aktif dan coba lagi.',
        ], $ok ? 200 : 503);
    }

    /**
     * @param array<string, mixed> $session
     */
    private function sessionResponse(array $session, bool $webhookConfigured): JsonResponse
    {
        $status = $session['status'] ?? 'UNKNOWN';

        return response()->json([
            'ok'        => true,
            'status'    => $status,
            'me'        => is_array($session['me'] ?? null) ? $session['me'] : null,
            'connected' => $status === WahaApiService::STATUS_WORKING,
            'webhook_configured' => $webhookConfigured,
            'qr_revision' => $status === WahaApiService::STATUS_SCAN_QR
                ? Cache::get('waha_qr_revision')
                : null,
        ]);
    }

    private function hasConfiguredWebhook(array $session): bool
    {
        $webhookUrl = trim((string) config('services.waha.webhook_url', ''));
        $webhookSecret = (string) config('services.waha.webhook_secret', '');

        return $this->hasValidWebhookSettings($webhookUrl, $webhookSecret)
            && $this->waha->hasWebhookConfiguration($session, $webhookUrl);
    }

    private function hasValidWebhookSettings(string $webhookUrl, string $webhookSecret): bool
    {
        $urlParts = parse_url($webhookUrl);

        return is_array($urlParts)
            && ($urlParts['scheme'] ?? null) === 'https'
            && !empty($urlParts['host'])
            && ($urlParts['path'] ?? '') === '/webhooks/waha'
            && !isset($urlParts['query'])
            && !isset($urlParts['fragment'])
            && $webhookSecret !== '';
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function qrResponse(array $payload): JsonResponse
    {
        return response()->json($payload)->header('Cache-Control', 'no-store, private');
    }

    private function unavailable(string $message): JsonResponse
    {
        return response()->json([
            'ok'        => false,
            'status'    => 'ERROR',
            'connected' => false,
            'message'   => $message,
        ], 503);
    }
}
