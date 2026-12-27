<?php

use App\Http\Controllers\WorldController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\MapController;

require __DIR__ . '/minecraft-waypoints.php';
require __DIR__ . '/minecraft-underground.php';
require __DIR__ . '/minecraft-storage.php';
require __DIR__ . '/minecraft-chunk3d.php';

Route::get('/', [WorldController::class, 'index'])
    ->name('worlds.index');

Route::get('/world-icon', [WorldController::class, 'icon'])
    ->name('worlds.icon');

Route::get('/world-map', [MapController::class, 'show'])
    ->name('worlds.map');

Route::post('/world-map/update', [MapController::class, 'update'])
    ->name('worlds.map.update');
