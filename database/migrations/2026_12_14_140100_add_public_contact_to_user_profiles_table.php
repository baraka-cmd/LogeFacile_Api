<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_profiles', function (Blueprint $table) {
            $table->string('public_phone', 20)->nullable()->after('phone');
            $table->boolean('contact_phone_visible')->default(false)->after('public_phone');
        });
    }

    public function down(): void
    {
        Schema::table('user_profiles', function (Blueprint $table) {
            $table->dropColumn(['public_phone', 'contact_phone_visible']);
        });
    }
};
