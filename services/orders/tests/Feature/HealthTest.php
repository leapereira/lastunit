<?php

use Illuminate\Support\Facades\DB;

it('responde 200 cuando PostgreSQL está disponible', function () {
    DB::shouldReceive('select')
        ->once()
        ->with('SELECT 1')
        ->andReturn([(object) ['?column?' => 1]]);

    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertExactJson(['status' => 'ok']);
});

it('responde 503 cuando PostgreSQL no está disponible', function () {
    DB::shouldReceive('select')
        ->once()
        ->with('SELECT 1')
        ->andThrow(new PDOException('PostgreSQL no disponible'));

    $this->getJson('/api/v1/health')
        ->assertStatus(503)
        ->assertExactJson(['status' => 'unavailable']);
});
