<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('annonces', function (Blueprint $table): void {
            $table->string('title', 255)->nullable()->change();
            $table->string('neighborhood', 150)->nullable()->change();
            $table->decimal('monthly_rent', 12, 2)->nullable()->change();
            $table->text('description')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('annonces')->whereNull('title')->update(['title' => 'Brouillon sans titre']);
        DB::table('annonces')->whereNull('neighborhood')->update(['neighborhood' => 'À compléter']);
        DB::table('annonces')->whereNull('monthly_rent')->update(['monthly_rent' => 0]);
        DB::table('annonces')->whereNull('description')->update(['description' => '']);

        Schema::table('annonces', function (Blueprint $table): void {
            $table->string('title', 255)->nullable(false)->change();
            $table->string('neighborhood', 150)->nullable(false)->change();
            $table->decimal('monthly_rent', 12, 2)->nullable(false)->change();
            $table->text('description')->nullable(false)->change();
        });
    }
};
