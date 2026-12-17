<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\Owner;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\Staff;
use App\Http\Controllers\WhatsAppWebhookController;
use App\Http\Controllers\WahaWebhookController;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
| Route Publik. hanya informasi (tidak ada pemesanan mandiri). Pemesanan lewat WhatsApp Business Pengelola. 

| Hanya informasi dan chatbot. Pemesanan melalui WhatsApp Business.
*/

Route::get('/', [PublicController::class, 'home'])
    ->middleware('throttle:60,1')
    ->name('home');

Route::get('/foto-kamar/{roomType}', [PublicController::class, 'roomTypePhoto'])
    ->whereNumber('roomType')
    ->name('room-types.photo');

Route::post('/chatbot', ChatbotController::class)
    ->middleware('throttle:20,1')
    ->name('chatbot');

Route::get('/verifikasi-invoice/{number}/{token}', [PublicController::class, 'verifyInvoice'])
    ->name('invoice.verify');

Route::get('/invoice/{token}/unduh', [PublicController::class, 'publicInvoicePdf'])
    ->middleware('signed')
    ->name('invoice.public.pdf');


/*
| WhatsApp Cloud API Webhook

| Harus berada di luar middleware auth agar Meta dapat mengaksesnya.
*/

Route::get('/webhooks/whatsapp', [
    WhatsAppWebhookController::class,
    'verify',
]);

Route::post('/webhooks/whatsapp', [
    WhatsAppWebhookController::class,
    'receive',
]);

Route::post('/webhooks/waha', [WahaWebhookController::class, 'receive'])
    ->name('waha.webhook');


/*
| Autentikasi Staff
*/

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])
        ->name('login');

    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:6,1');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

/*
| Route Pengguna yang Sudah Login
*/

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', function () {
        $user = Auth::user();

        if (! ($user instanceof User)) {
            abort(403);
        }

        return redirect()->route(
            $user->isOwner() ? 'owner.dashboard' : 'staff.dashboard'
        );
    })->name('dashboard');

    Route::get('/profil', [ProfileController::class, 'edit'])
        ->name('profile.edit');

    Route::put('/profil', [ProfileController::class, 'update'])
        ->name('profile.update');

    Route::put('/profil/password', [ProfileController::class, 'updatePassword'])
        ->name('profile.password');


    /*
    | Dapat dibaca Owner (Pemantau) dan Pengelola
    */

    Route::middleware('role:owner,pengelola')->group(function () {
        Route::get('/kalender', [Staff\CalendarController::class, 'index'])
            ->name('calendar');
        Route::get('/reservasi', [Staff\ReservationController::class, 'index'])
            ->name('reservations.index');
        Route::get('/reservasi/ekspor-csv', [Staff\ReservationController::class, 'exportCsv'])
            ->name('reservations.export.csv');
        Route::get('/reservasi/{reservation}', [Staff\ReservationController::class, 'show'])
            ->whereNumber('reservation')
            ->name('reservations.show');
        Route::get('/invoice/{invoice}/pdf', [Staff\InvoiceController::class, 'pdf'])
            ->whereNumber('invoice')
            ->name('invoices.pdf');
    });

// Pengguna operasional: Pengelola (Admin Sosmed + Admin Lapangan)

    Route::middleware('role:pengelola')->group(function () {
        Route::get('/pengelola/dashboard', [Staff\DashboardController::class, 'index'])
            ->name('staff.dashboard');
        Route::get('/pengelola/whatsapp', [Staff\WhatsAppInboxController::class, 'index'])
            ->name('staff.whatsapp.index');
        Route::get('/pengelola/whatsapp/unread', [Staff\WhatsAppInboxController::class, 'unread'])
            ->middleware('throttle:120,1')
            ->name('staff.whatsapp.unread');
        Route::get('/pengelola/whatsapp/ai-status', [Staff\WhatsAppInboxController::class, 'aiStatus'])
            ->middleware('throttle:30,1')
            ->name('staff.whatsapp.ai-status');
        Route::post('/pengelola/whatsapp/ai-mode', [Staff\WhatsAppInboxController::class, 'toggleAiMode'])
            ->middleware('throttle:30,1')
            ->name('staff.whatsapp.ai-mode');
        Route::post('/pengelola/whatsapp/ai-mode/disable', [Staff\WhatsAppInboxController::class, 'disableAiMode'])
            ->middleware('throttle:10,1,whatsapp-ai-mode-disable')
            ->name('staff.whatsapp.ai-mode.disable');
        Route::post('/pengelola/whatsapp/integration/embedded-signup', [
            Staff\WhatsAppIntegrationController::class,
            'completeEmbeddedSignup',
        ])->middleware('throttle:5,1')
            ->name('staff.whatsapp.integration.embedded-signup');
        Route::post('/pengelola/whatsapp/integration/check', [
            Staff\WhatsAppIntegrationController::class,
            'checkConnection',
        ])->middleware('throttle:10,1')
            ->name('staff.whatsapp.integration.check');
        Route::post('/pengelola/whatsapp/integration/sync', [
            Staff\WhatsAppIntegrationController::class,
            'requestBusinessAppDataSync',
        ])->middleware('throttle:4,1')
            ->name('staff.whatsapp.integration.sync');
        Route::get('/pengelola/whatsapp/{conversation}', [Staff\WhatsAppInboxController::class, 'show'])
            ->whereNumber('conversation')
            ->name('staff.whatsapp.show');
        Route::post('/pengelola/whatsapp/{conversation}/reply', [Staff\WhatsAppInboxController::class, 'reply'])
            ->whereNumber('conversation')
            ->middleware('throttle:10,1')
            ->name('staff.whatsapp.reply');
        Route::post('/pengelola/whatsapp/{conversation}/messages/{message}/retry', [
            Staff\WhatsAppInboxController::class,
            'retryWahaReply',
        ])->whereNumber(['conversation', 'message'])
            ->middleware('throttle:5,1')
            ->name('staff.whatsapp.reply.retry');
        Route::post('/pengelola/whatsapp/{conversation}/takeover', [Staff\WhatsAppInboxController::class, 'takeover'])
            ->whereNumber('conversation')
            ->name('staff.whatsapp.takeover');
        Route::post('/pengelola/whatsapp/{conversation}/return-to-ai', [Staff\WhatsAppInboxController::class, 'returnToAi'])
            ->whereNumber('conversation')
            ->name('staff.whatsapp.return-to-ai');
        Route::get('/pengelola/api/kamar-tersedia', [Staff\ApiController::class, 'availableRooms'])
            ->name('staff.api.rooms');

        Route::post('/pengelola/api/ekstrak-wa', [Staff\ApiController::class, 'extractWhatsApp'])
            ->name('staff.api.extract-wa');

        // WAHA session management (QR Code, status, disconnect)
        Route::get('/pengelola/waha/status', [Staff\WahaSessionController::class, 'status'])
            ->middleware('throttle:60,1')
            ->name('staff.waha.status');
        Route::post('/pengelola/waha/connect', [Staff\WahaSessionController::class, 'connect'])
            ->middleware('throttle:10,1')
            ->name('staff.waha.connect');
        Route::get('/pengelola/waha/qr', [Staff\WahaSessionController::class, 'qr'])
            ->middleware('throttle:30,1')
            ->name('staff.waha.qr');
        Route::post('/pengelola/waha/disconnect', [Staff\WahaSessionController::class, 'disconnect'])
            ->middleware('throttle:5,1')
            ->name('staff.waha.disconnect');


        // Reservasi
        Route::get('/reservasi/buat', [Staff\ReservationController::class, 'create'])
            ->name('reservations.create');

        Route::post('/reservasi', [Staff\ReservationController::class, 'store'])
            ->name('reservations.store');

        Route::get('/reservasi/{reservation}/ubah', [Staff\ReservationController::class, 'edit'])
            ->whereNumber('reservation')
            ->name('reservations.edit');

        Route::put('/reservasi/{reservation}', [Staff\ReservationController::class, 'update'])
            ->whereNumber('reservation')
            ->name('reservations.update');


        // Pembayaran dan status reservasi
        Route::post('/reservasi/{reservation}/pembayaran', [Staff\PaymentController::class, 'store'])
            ->whereNumber('reservation')
            ->name('reservations.payments.store');

        Route::post('/reservasi/{reservation}/check-in', [Staff\ReservationController::class, 'checkIn'])
            ->whereNumber('reservation')
            ->name('reservations.check-in');

        Route::post('/reservasi/{reservation}/check-out', [Staff\ReservationController::class, 'checkOut'])
            ->whereNumber('reservation')
            ->name('reservations.check-out');

        Route::post('/reservasi/{reservation}/no-show', [Staff\ReservationController::class, 'noShow'])
            ->whereNumber('reservation')
            ->name('reservations.no-show');

        Route::post('/reservasi/{reservation}/batal', [Staff\ReservationController::class, 'cancel'])
            ->whereNumber('reservation')
            ->name('reservations.cancel');

        Route::post('/reservasi/{reservation}/ota-blokir', [Staff\ReservationController::class, 'otaBlock'])
            ->whereNumber('reservation')
            ->name('reservations.ota-block');

        Route::post('/reservasi/{reservation}/ota-buka', [Staff\ReservationController::class, 'otaUnblock'])
            ->whereNumber('reservation')
            ->name('reservations.ota-unblock');


        // Invoice
        Route::get('/invoice/{invoice}/whatsapp', [Staff\InvoiceController::class, 'whatsapp'])
            ->whereNumber('invoice')
            ->name('invoices.whatsapp');


        // Kamar
        Route::get('/kamar', [Staff\RoomController::class, 'index'])
            ->name('rooms.index');

        Route::post('/kamar/{room}/status', [Staff\RoomController::class, 'updateStatus'])
            ->whereNumber('room')
            ->name('rooms.status');

        Route::post('/kamar/tipe/{roomType}/foto', [Staff\RoomController::class, 'updatePhoto'])
            ->whereNumber('roomType')
            ->name('rooms.types.photo.update');

        Route::delete('/kamar/tipe/{roomType}/foto', [Staff\RoomController::class, 'deletePhoto'])
            ->whereNumber('roomType')
            ->name('rooms.types.photo.delete');
    });


    
    //  Owner: Pemantau dan Data Master

    Route::middleware('role:owner')
        ->prefix('owner')
        ->name('owner.')
        ->group(function () {

            Route::get('/dashboard', [Owner\DashboardController::class, 'index'])
                ->name('dashboard');

            Route::get('/analitik', [Owner\AnalyticsController::class, 'index'])
                ->name('analytics');

            Route::get('/pembayaran', [Owner\PaymentReportController::class, 'index'])
                ->name('payments');

            Route::get('/pengeluaran', [Owner\ExpenseController::class, 'index'])
                ->name('expenses.index');

            Route::post('/pengeluaran', [Owner\ExpenseController::class, 'store'])
                ->name('expenses.store');

            Route::delete('/pengeluaran/{expense}', [Owner\ExpenseController::class, 'destroy'])
                ->name('expenses.destroy');

            Route::get('/audit', [Owner\AuditController::class, 'index'])
                ->name('audit');


            // Tipe Kamar
            Route::get('/tipe-kamar', [Owner\RoomTypeController::class, 'index'])
                ->name('room-types.index');

            Route::get('/tipe-kamar/tambah', [Owner\RoomTypeController::class, 'create'])
                ->name('room-types.create');

            Route::post('/tipe-kamar', [Owner\RoomTypeController::class, 'store'])
                ->name('room-types.store');

            Route::get('/tipe-kamar/{roomType}/ubah', [Owner\RoomTypeController::class, 'edit'])
                ->name('room-types.edit');

            Route::put('/tipe-kamar/{roomType}', [Owner\RoomTypeController::class, 'update'])
                ->name('room-types.update');


            // Unit Kamar
            Route::get('/unit-kamar', [Owner\RoomController::class, 'index'])
                ->name('rooms.index');

            Route::get('/unit-kamar/tambah', [Owner\RoomController::class, 'create'])
                ->name('rooms.create');

            Route::post('/unit-kamar', [Owner\RoomController::class, 'store'])
                ->name('rooms.store');

            Route::get('/unit-kamar/{room}/ubah', [Owner\RoomController::class, 'edit'])
                ->name('rooms.edit');

            Route::put('/unit-kamar/{room}', [Owner\RoomController::class, 'update'])
                ->name('rooms.update');


            // Pengguna
            Route::get('/pengguna', [Owner\UserController::class, 'index'])
                ->name('users.index');

            Route::get('/pengguna/tambah', [Owner\UserController::class, 'create'])
                ->name('users.create');

            Route::post('/pengguna', [Owner\UserController::class, 'store'])
                ->name('users.store');

            Route::get('/pengguna/{user}/ubah', [Owner\UserController::class, 'edit'])
                ->name('users.edit');

            Route::put('/pengguna/{user}', [Owner\UserController::class, 'update'])
                ->name('users.update');
        });
});
