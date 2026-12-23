<?php

namespace Tests\Feature;

use Tests\TestCase;

class ReadinessEndpointTest extends TestCase
{
    public function test_ready_confirms_database_connectivity_without_exposing_data(): void
    {
        $this->getJson('/ready')
            ->assertOk()
            ->assertExactJson(['status' => 'ok']);
    }
}
