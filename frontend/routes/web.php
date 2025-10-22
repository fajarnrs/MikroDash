<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\BackupDownloadController;
use App\Http\Controllers\TrafficDataController;

Route::get('/', function () {
    return view('welcome');
});

// Traffic data API routes (for dashboard widgets)
Route::prefix('api/traffic')->group(function () {
    Route::get('/routers', [TrafficDataController::class, 'getRouters']);
    Route::get('/routers/{routerId}/interfaces', [TrafficDataController::class, 'getInterfaces']);
    Route::get('/data', [TrafficDataController::class, 'getTrafficData']);
    Route::get('/live/{routerId}/{interfaceName}', [TrafficDataController::class, 'getLiveTrafficData']);
});

// Simple router info API for local-only access (used by backup script)
Route::get('/api/router/{id}', [\App\Http\Controllers\RouterApiController::class, 'getRouter']);

// Backup file download routes
Route::get('/backup/download/{storage}/{path}', [BackupDownloadController::class, 'download'])
    ->name('backup.download')
    ->where('path', '.*');

Route::get('/backup/preview/{storage}/{path}', [BackupDownloadController::class, 'preview'])
    ->name('backup.preview')
    ->where('path', '.*');

// BackupFile resource routes
Route::get('/admin/backup-files/browse/{storage}/download', [BackupDownloadController::class, 'downloadFromBrowse'])
    ->name('filament.admin.resources.backup-files.download');

Route::get('/admin/backup-files/browse/{storage}/preview', [BackupDownloadController::class, 'previewFromBrowse'])
    ->name('filament.admin.resources.backup-files.preview');

Route::delete('/admin/backup-files/browse/{storage}/delete', [BackupDownloadController::class, 'deleteFromBrowse'])
    ->name('filament.admin.resources.backup-files.delete');
