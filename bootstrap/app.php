<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->prepend(\Illuminate\Http\Middleware\HandleCors::class);

        $middleware->validateCsrfTokens(except: [
            'api/dorms',
            'api/dorms/*',
            'api/rooms',
            'api/rooms/*',
            'api/bookings',
            'api/bookings/*',
            'api/residents',
            'api/residents/*',
            'api/payments',
            'api/payments/*',
            'api/documents',
            'api/documents/*',
            'api/maintenance-requests',
            'api/maintenance-requests/*',
            'api/maintenance-staff',
            'api/maintenance-staff/*',
            'api/reviews',
            'api/reviews/*',
            'api/notifications',
            'api/notifications/*',
            'api/facilities',
            'api/facilities/*',
            'api/images',
            'api/images/*',
            'api/admins',
            'api/admins/*',
            'api/room-availabilities',
            'api/room-availabilities/*',
            'api/room-facilities',
            'api/room-facilities/*',
            'api/forgot-password',
            'api/reset-password',
            'api/verify-email',
            'api/residents/resend-verification',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();