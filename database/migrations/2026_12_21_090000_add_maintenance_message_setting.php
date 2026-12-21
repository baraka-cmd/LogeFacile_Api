<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->insertOrIgnore([
            'key' => 'maintenance_message',
            'value' => null,
            'group' => 'communication',
            'type' => 'string',
            'description' => 'Message informatif public lié à une maintenance. Ne met pas la plateforme en mode maintenance.',
            'is_public' => true,
            'is_active' => true,
            'version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Keep the configured value when rolling application code back.
    }
};
