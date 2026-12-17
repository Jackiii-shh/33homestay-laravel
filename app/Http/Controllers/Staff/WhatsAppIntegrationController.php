<?php

namespace App\Http\Controllers\Staff;

use App\Exceptions\WhatsAppIntegrationException;
use App\Http\Controllers\Controller;
use App\Services\WhatsAppIntegrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WhatsAppIntegrationController extends Controller
{
    public function completeEmbeddedSignup(
        Request $request,
        WhatsAppIntegrationService $integration
    ): JsonResponse {
        $event = $request->input('event');
        $knownEvents = [
            'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING',
            'CANCEL',
            'ERROR',
        ];
        Log::info('WhatsApp Embedded Signup callback received.', [
            'has_authorization_code' => \is_string($request->input('code')) && $request->input('code') !== '',
            'has_waba_id' => \is_string($request->input('waba_id')) && $request->input('waba_id') !== '',
            'has_phone_number_id' => \is_string($request->input('phone_number_id')) && $request->input('phone_number_id') !== '',
            'has_state' => \is_string($request->input('state')) && $request->input('state') !== '',
            'event' => \in_array($event, $knownEvents, true) ? $event : 'other',
        ]);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:4096'],
            'waba_id' => ['required', 'string', 'regex:/^\d{1,64}$/D'],
            'phone_number_id' => ['required', 'string', 'regex:/^\d{1,64}$/D'],
            'event' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'size:64'],
        ]);
        $expectedState = $request->session()->get('whatsapp_embedded_signup_state');

        if (
            !is_string($expectedState) ||
            !hash_equals($expectedState, $validated['state'])
        ) {
            Log::warning('WhatsApp Embedded Signup callback rejected.', [
                'reason' => 'session_state_mismatch',
            ]);

            return response()->json([
                'message' => 'Sesi onboarding tidak valid. Muat ulang halaman lalu coba kembali.',
            ], 419);
        }

        $request->session()->forget('whatsapp_embedded_signup_state');

        try {
            $saved = $integration->completeCoexistenceOnboarding(
                $validated['code'],
                $validated['waba_id'],
                $validated['phone_number_id'],
                $validated['event']
            );
        } catch (WhatsAppIntegrationException $exception) {
            Log::warning('WhatsApp Embedded Signup: Onboarding was not activated.', [
                'reason' => $exception->getMessage(),
            ]);

            return response()->json([
                'message' => $this->onboardingErrorMessage($exception->getMessage()),
            ], 422);
        }

        Log::info('WhatsApp Embedded Signup callback completed.', [
            'status' => $saved->status,
            'is_on_biz_app' => $saved->is_on_biz_app,
            'platform_type' => $saved->platform_type,
        ]);

        return response()->json([
            'status' => $saved->status,
            'business_name' => $saved->business_name,
            'display_phone_number' => $saved->display_phone_number,
            'waba_id' => $saved->waba_id,
            'phone_number_id' => $saved->phone_number_id,
            'platform_type' => $saved->platform_type,
            'is_on_biz_app' => $saved->is_on_biz_app,
            'message' => 'Nomor WhatsApp Business App berhasil diverifikasi dan terhubung ke Cloud API.',
        ]);
    }

    public function checkConnection(WhatsAppIntegrationService $integration): JsonResponse
    {
        try {
            return response()->json($integration->checkConnection());
        } catch (WhatsAppIntegrationException $exception) {
            Log::warning('WhatsApp integration: Connection check failed.', [
                'reason' => $exception->getMessage(),
            ]);

            return response()->json([
                'status' => 'ERROR',
                'message' => $this->connectionErrorMessage($exception->getMessage()),
            ], 422);
        }
    }

    public function requestBusinessAppDataSync(
        Request $request,
        WhatsAppIntegrationService $integration
    ): JsonResponse {
        $validated = $request->validate([
            'sync_type' => ['required', 'string', 'in:contacts,history'],
            'consent' => ['required', 'accepted'],
        ]);

        try {
            $result = $integration->requestBusinessAppDataSync(
                $validated['sync_type'],
                (int) $request->user()->getAuthIdentifier()
            );
        } catch (WhatsAppIntegrationException $exception) {
            $statusColumn = $validated['sync_type'] === 'history'
                ? 'history_sync_status'
                : 'contacts_sync_status';
            Log::warning('WhatsApp coexistence sync: Request was not accepted.', [
                'sync_type' => $validated['sync_type'],
                'reason' => $exception->getMessage(),
            ]);

            return response()->json([
                'status' => 'ERROR',
                'sync_status' => \App\Models\WhatsAppIntegration::query()
                    ->primary()
                    ->value($statusColumn),
                'message' => $this->syncErrorMessage($exception->getMessage()),
            ], 422);
        }

        return response()->json([
            'sync_type' => $result['sync_type'],
            'status' => $result['status'],
            'message' => $result['sync_type'] === 'history'
                ? 'Permintaan riwayat dikirim ke Meta. Persetujuan tambahan mungkin diperlukan di WhatsApp Business App.'
                : 'Permintaan sinkronisasi kontak dikirim ke Meta.',
        ]);
    }

    private function onboardingErrorMessage(string $reason): string
    {
        return match ($reason) {
            'coexistence_flow_not_completed' => 'Flow Coexistence belum selesai. Gunakan onboarding WhatsApp Business App, bukan flow Cloud API biasa.',
            'onboarding_asset_mismatch',
            'meta_phone_number_identity_mismatch',
            'phone_number_not_in_configured_waba' => 'WABA atau Phone Number ID hasil onboarding tidak cocok dengan aset yang dikonfigurasi.',
            'meta_oauth_configuration_missing' => 'Konfigurasi App ID, App Secret, atau API version belum lengkap.',
            'encryption_key_missing' => 'APP_KEY Laravel belum diatur; token tidak dapat disimpan dengan aman.',
            'meta_token_exchange_failed' => 'Meta tidak dapat menukar authorization code. Mulai ulang Embedded Signup karena code hanya berlaku singkat.',
            'phone_not_connected_for_coexistence' => 'Meta belum mengonfirmasi nomor sebagai Cloud API yang tetap terhubung ke WhatsApp Business App.',
            'meta_phone_validation_failed',
            'meta_waba_validation_failed',
            'meta_network_request_failed' => 'Meta gagal merespons. Periksa koneksi server lalu coba kembali.',
            'meta_waba_subscription_failed' => 'Aset sudah diverifikasi, tetapi subscription webhook WABA oleh aplikasi gagal.',
            default => 'Onboarding belum berhasil. Periksa konfigurasi dan izin Meta, lalu coba kembali.',
        };
    }

    private function connectionErrorMessage(string $reason): string
    {
        return match ($reason) {
            'whatsapp_connection_configuration_missing' => 'Token, Phone Number ID, atau API version belum dikonfigurasi.',
            'meta_phone_number_identity_mismatch' => 'Meta mengembalikan identitas nomor yang tidak sesuai.',
            'meta_network_request_failed' => 'Meta gagal merespons. Periksa koneksi server lalu coba kembali.',
            default => 'Meta tidak dapat memverifikasi koneksi. Periksa token, izin, status nomor, dan coba kembali.',
        };
    }

    private function syncErrorMessage(string $reason): string
    {
        return match ($reason) {
            'invalid_sync_type' => 'Jenis sinkronisasi tidak valid.',
            'coexistence_not_connected' => 'Hubungkan dan verifikasi nomor Coexistence terlebih dahulu.',
            'business_access_token_expired' => 'Token akses bisnis sudah kedaluwarsa. Perbarui kredensial melalui proses resmi.',
            'sync_already_requested' => 'Permintaan sinkronisasi ini sudah pernah dimulai dan tidak dapat diulang.',
            'history_sync_window_expired' => 'Batas 24 jam untuk meminta sinkronisasi riwayat setelah Coexistence selesai sudah lewat. Kontak dan pesan baru tetap dapat diterima.',
            'meta_sync_request_unknown' => 'Meta mungkin sudah menerima permintaan, tetapi konfirmasi tidak diterima. Jangan ulangi karena permintaan hanya dapat dilakukan sekali.',
            'meta_sync_request_failed' => 'Meta menolak permintaan sinkronisasi. Periksa izin dan status onboarding.',
            'whatsapp_connection_configuration_missing' => 'Konfigurasi Graph API belum lengkap.',
            default => 'Permintaan sinkronisasi gagal. Periksa status integrasi sebelum mencoba tindakan lain.',
        };
    }
}
