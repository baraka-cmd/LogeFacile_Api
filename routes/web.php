<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

Route::get('/ready', function () {
    try {
        DB::select('SELECT 1');

        if (config('queue.default') === 'database') {
            $queueTable = config('queue.connections.database.table', 'jobs');
            $hasQueuePrimaryKey = collect(Schema::getIndexes($queueTable))->contains(
                fn (array $index): bool => ($index['primary'] ?? false)
                    && ($index['columns'] ?? []) === ['id']
            );

            if (! $hasQueuePrimaryKey) {
                return response()->json(['status' => 'unavailable'], 503);
            }
        }

        return response()->json(['status' => 'ok']);
    } catch (Throwable) {
        return response()->json(['status' => 'unavailable'], 503);
    }
})->name('health.ready');
