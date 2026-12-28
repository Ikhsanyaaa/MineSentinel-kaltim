<?php

use App\Http\Controllers\Api\ZoneController;
use Illuminate\Support\Facades\Route;

Route::get('/zones/geojson', [ZoneController::class, 'geojson']);
Route::get('/zones/{zone}/logs', [ZoneController::class, 'logs']);
