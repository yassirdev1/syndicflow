<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ResidenceLedgerController;
use App\Http\Controllers\Api\SuperAdminController;
use App\Http\Controllers\Api\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', fn () => response()->json(['status' => 'ok', 'service' => 'syndicflow-api']));
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);

        Route::get('/residences/{residence}/ledger', [ResidenceLedgerController::class, 'show']);
        Route::prefix('super-admin')->middleware('super_admin')->group(function (): void {
            Route::get('/overview', [SuperAdminController::class, 'overview']);
            Route::get('/audit-logs', [SuperAdminController::class, 'auditLogs']);
            Route::post('/tenants', [SuperAdminController::class, 'createTenant']);
            Route::patch('/tenants/{tenantId}/subscription', [SuperAdminController::class, 'updateSubscription']);
            Route::patch('/tenants/{tenantId}/plan', [SuperAdminController::class, 'updatePlan']);
            Route::delete('/tenants/{tenantId}', [SuperAdminController::class, 'archiveTenant']);
            Route::get('/tenants/{tenantId}', [SuperAdminController::class, 'workspace']);
            Route::get('/tenants/{tenantId}/workspace', [SuperAdminController::class, 'workspace']);
        });

        Route::middleware('tenant.active')->group(function (): void {
            Route::post('/residences', [ResidenceLedgerController::class, 'storeResidence']);
            Route::post('/lots', [ResidenceLedgerController::class, 'storeLot']);
            Route::get('/team', [AuthController::class, 'team']);
            Route::post('/team', [AuthController::class, 'addTeamMember']);
            Route::get('/dashboard', [WorkspaceController::class, 'dashboard']);
            Route::post('/charge-calls', [WorkspaceController::class, 'generateCall']);
            Route::post('/payments', [WorkspaceController::class, 'recordPayment']);
            Route::patch('/lots/{lot}/occupancy', [ResidenceLedgerController::class, 'updateOccupancy']);
            Route::get('/payments/{id}/receipt', [WorkspaceController::class, 'receipt']);
            Route::get('/notifications', [WorkspaceController::class, 'notifications']);
            Route::post('/notifications/read-all', [WorkspaceController::class, 'markNotificationsRead']);
            Route::post('/reminders', [WorkspaceController::class, 'remind']);
            Route::post('/import', [WorkspaceController::class, 'import']);
        });
    });
});
