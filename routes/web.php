<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/ready', function () {
    try {
        DB::select('SELECT 1');

        return response()->json(['status' => 'ok']);
    } catch (\Throwable) {
        return response()->json(['status' => 'unavailable'], 503);
    }
})->name('health.ready');
