
<?php

use App\Http\Middleware\EnsureRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(
            at: ['127.0.0.1', '::1'],
            headers: Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PROTO,
        );

        // Middleware alias untuk role pengguna
        $middleware->alias([
            'role' => EnsureRole::class,
        ]);

        // Webhook eksternal Meta dan WAHA tidak mengirim token CSRF Laravel.
        $middleware->validateCsrfTokens(except: [
            'webhooks/whatsapp',
            'webhooks/waha',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
