<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReadinessEndpointTest extends TestCase
{
    public function test_ready_confirms_database_connectivity_without_exposing_data(): void
    {
        $this->getJson('/ready')
            ->assertOk()
            ->assertExactJson(['status' => 'ok']);
    }

    public function test_ready_rejects_database_queue_without_jobs_primary_key(): void
    {
        config(['queue.default' => 'database']);

        Schema::dropIfExists('jobs');
        Schema::create('jobs', function (Blueprint $table): void {
            $table->unsignedBigInteger('id');
        });

        $this->getJson('/ready')
            ->assertStatus(503)
            ->assertExactJson(['status' => 'unavailable']);

        Schema::drop('jobs');
        Schema::create('jobs', function (Blueprint $table): void {
            $table->id();
        });

        $this->getJson('/ready')
            ->assertOk()
            ->assertExactJson(['status' => 'ok']);
    }
}
