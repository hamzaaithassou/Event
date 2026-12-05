<?php

use App\Http\Controllers\Api\AuthController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/health', function (): JsonResponse {
    try {
        DB::connection()->getPdo();
        DB::select('SELECT 1');

        return response()->json([
            'status' => 'ok',
            'app' => config('app.name'),
            'database' => [
                'connected' => true,
                'driver' => config('database.default'),
                'name' => DB::connection()->getDatabaseName(),
            ],
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'status' => 'error',
            'app' => config('app.name'),
            'database' => [
                'connected' => false,
                'driver' => config('database.default'),
                'message' => config('app.debug') ? $e->getMessage() : 'Impossible de se connecter à la base de données.',
            ],
        ], 503);
    }
});

Route::prefix('auth')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

