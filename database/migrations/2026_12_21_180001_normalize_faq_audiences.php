<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('faqs') || !Schema::hasColumn('faqs', 'audience')) {
            return;
        }

        // These mappings are already the API's explicit legacy compatibility contract.
        DB::table('faqs')->where('audience', 'client')->update(['audience' => 'tenant']);
        DB::table('faqs')->where('audience', 'seller')->update(['audience' => 'owner']);
    }

    public function down(): void
    {
        // Keep normalized data; converting tenant/owner back would corrupt newer rows.
    }
};
