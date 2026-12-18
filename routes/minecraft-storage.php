<?php

use App\Http\Controllers\MinecraftStorageController;
use Illuminate\Support\Facades\Route;

Route::get('/world-storage', [MinecraftStorageController::class, 'index'])->name('worlds.storage');
Route::get('/world-storage/cleanup', [MinecraftStorageController::class, 'preview'])->name('worlds.storage.cleanup.preview');
Route::post('/world-storage/cleanup', [MinecraftStorageController::class, 'destroy'])->name('worlds.storage.cleanup.destroy');

Route::get('/world-storage/backup', [\App\Http\Controllers\MinecraftBackupController::class, 'download'])->name('worlds.storage.backup.download');
Route::post('/world-storage/backup/preview', [\App\Http\Controllers\MinecraftBackupController::class, 'preview'])->name('worlds.storage.backup.preview');
Route::post('/world-storage/backup/restore', [\App\Http\Controllers\MinecraftBackupController::class, 'restore'])->name('worlds.storage.backup.restore');
