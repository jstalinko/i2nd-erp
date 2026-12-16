<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('health endpoints respond ok without leaking sensitive data', function () {
    $this->get('/up')->assertOk();

    $response = $this->getJson('/health')
        ->assertOk()
        ->assertJsonStructure([
            'status',
            'checks' => ['database'],
            'timestamp_utc',
        ])
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('checks.database', 'ok');

    $body = $response->getContent();
    expect($body)->not->toContain('DB_PASSWORD')
        ->and($body)->not->toContain('APP_KEY');
});
