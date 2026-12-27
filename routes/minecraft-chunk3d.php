<?php

use App\Http\Controllers\MinecraftChunk3DController;
use Illuminate\Support\Facades\Route;

Route::get('/world-3d', [MinecraftChunk3DController::class, 'show'])->name('worlds.chunk3d');
Route::get('/world-3d/data', [MinecraftChunk3DController::class, 'data'])->name('worlds.chunk3d.data');
