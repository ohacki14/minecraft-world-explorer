<?php

use App\Http\Controllers\MinecraftWaypointController;
use Illuminate\Support\Facades\Route;

Route::get('/world-waypoints', [MinecraftWaypointController::class, 'index'])->name('worlds.waypoints.index');
Route::post('/world-waypoints', [MinecraftWaypointController::class, 'save'])->name('worlds.waypoints.save');
Route::delete('/world-waypoints', [MinecraftWaypointController::class, 'destroy'])->name('worlds.waypoints.destroy');

Route::post('/world-waypoints/import', [MinecraftWaypointController::class, 'import'])->name('worlds.waypoints.import');
