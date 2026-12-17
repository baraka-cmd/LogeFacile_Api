<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Preserve an unknown value for draft listings; publication validates completeness.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('annonces', function (Blueprint $table): void {
            $table->string('property_type', 30)->nullable()->default(null)->change();
            $table->unsignedSmallInteger('bedrooms')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        DB::table('annonces')->whereNull('property_type')->update(['property_type' => 'apartment']);
        DB::table('annonces')->whereNull('bedrooms')->update(['bedrooms' => 0]);

        Schema::table('annonces', function (Blueprint $table): void {
            $table->string('property_type', 30)->nullable(false)->default('apartment')->change();
            $table->unsignedSmallInteger('bedrooms')->nullable(false)->default(0)->change();
        });
    }
};
