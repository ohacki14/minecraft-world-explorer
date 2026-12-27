<?php

use App\Http\Controllers\MinecraftUndergroundController;
use Illuminate\Support\Facades\Route;

Route::post('/world-underground', [MinecraftUndergroundController::class, 'show'])->name('worlds.underground.show');
Route::get('/world-nether', [MinecraftUndergroundController::class, 'nether'])->name('worlds.nether');
