<?php

use App\Http\Controllers\Internal\MayaSandboxController;
use App\Http\Controllers\MayaSandboxWebhookController;
use App\Http\Middleware\VerifyNativeMayaRequest;
use Illuminate\Support\Facades\Route;

Route::prefix('internal/maya')->middleware([VerifyNativeMayaRequest::class, 'throttle:30,1'])->group(function (): void {
    Route::post('/checkouts', [MayaSandboxController::class, 'create']);
    Route::get('/attempts', [MayaSandboxController::class, 'show']);
    Route::get('/attempts/{reference}', [MayaSandboxController::class, 'showByReference'])
        ->where('reference', '[A-Za-z0-9-]{1,36}');
    Route::post('/attempts/{reference}/reconcile', [MayaSandboxController::class, 'reconcile'])
        ->where('reference', '[A-Za-z0-9-]{1,36}');
});

Route::post('/webhooks/maya/sandbox', [MayaSandboxWebhookController::class, 'receive'])
    ->middleware('throttle:30,1');
