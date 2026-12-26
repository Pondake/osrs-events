<?php

use App\Http\Controllers\Api\BrevoWebhookController;
use App\Http\Controllers\Api\RunelitePluginController;
use App\Http\Middleware\AuthenticatePluginToken;
use App\Http\Middleware\RecordPluginRequest;
use Illuminate\Support\Facades\Route;

// Polled by open pages during a deploy, see resources/js/Support/siteUpdate.js.
Route::get('/ping', fn () => response()->noContent())->name('ping');

Route::post('/mail/brevo', BrevoWebhookController::class)->middleware('throttle:300,1')->name('mail.brevo');

Route::prefix('plugin/v1')
    ->middleware([RecordPluginRequest::class, AuthenticatePluginToken::class, 'throttle:runelite-plugin'])
    ->group(function () {
        Route::get('/events', [RunelitePluginController::class, 'events']);
        Route::post('/completions', [RunelitePluginController::class, 'complete']);
        // Separate from /events because it writes: the client says which
        // character it is signed in as, and a matching one proves the name.
        Route::post('/identity', [RunelitePluginController::class, 'identity']);
    });
