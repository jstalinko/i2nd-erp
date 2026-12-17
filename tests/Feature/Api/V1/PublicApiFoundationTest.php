<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    RateLimiter::clear('public-api:127.0.0.1');
    RateLimiter::clear('public-api-search:127.0.0.1');
    RateLimiter::clear('public-api-availability:127.0.0.1');
});

test('public api v1 health endpoint returns standard envelope without leaking internals', function (): void {
    $response = $this->get('/api/v1/health');

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonStructure([
            'success',
            'message',
            'data' => ['status', 'service'],
            'meta' => ['version', 'timestamp'],
        ])
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.status', 'ok')
        ->assertJsonPath('data.service', 'public-api')
        ->assertJsonPath('meta.version', 'v1');

    expect((string) $response->headers->get('Cache-Control'))->toContain('no-store');
    expect($response->headers->has('X-RateLimit-Limit'))->toBeTrue();
    expect($response->headers->has('X-RateLimit-Remaining'))->toBeTrue();

    $rawBody = (string) $response->getContent();
    expect($rawBody)
        ->not->toContain('DB_PASSWORD')
        ->not->toContain('APP_KEY')
        ->not->toContain('sqlite')
        ->not->toContain('mysql')
        ->not->toContain('mariadb');
});

test('unknown public api endpoint returns standardized 404 json even without accept header', function (): void {
    $response = $this->get('/api/v1/non-existent-endpoint');

    $response->assertNotFound()
        ->assertHeader('Content-Type', 'application/json')
        ->assertExactJson([
            'success' => false,
            'message' => 'Endpoint not found',
            'errors' => [],
            'data' => null,
        ]);

    // Verify errors is encoded as JSON object {} rather than JSON array []
    expect((string) $response->getContent())->toContain('"errors":{}');
});

test('disallowed http method on public api returns standardized 405 json', function (): void {
    $response = $this->post('/api/v1/health');

    $response->assertStatus(405)
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Method not allowed')
        ->assertJsonPath('data', null);
});

test('validation error on public api route returns standardized 422 json', function (): void {
    Route::prefix('api/v1')
        ->middleware(['api', 'force.json'])
        ->get('/_test-validation', static function (Request $request): void {
            $request->validate([
                'per_page' => ['required', 'integer', 'max:50'],
            ]);
        });

    $response = $this->get('/api/v1/_test-validation?per_page=500');

    $response->assertStatus(422)
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Validation failed')
        ->assertJsonPath('data', null)
        ->assertJsonStructure([
            'success',
            'message',
            'errors' => ['per_page'],
            'data',
        ]);
});

test('unhandled exception on public api never exposes stack trace or internal error message', function (): void {
    config()->set('app.debug', true);

    Route::prefix('api/v1')
        ->middleware(['api', 'force.json'])
        ->get('/_test-crash', static function (): void {
            throw new RuntimeException('SENSITIVE_SQL_CONNECTION_DETAILS_LEAK');
        });

    $response = $this->get('/api/v1/_test-crash');

    $response->assertStatus(500)
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Internal server error')
        ->assertJsonPath('data', null);

    $rawBody = (string) $response->getContent();
    expect($rawBody)
        ->not->toContain('SENSITIVE_SQL_CONNECTION_DETAILS_LEAK')
        ->not->toContain('RuntimeException')
        ->not->toContain('trace');
});

test('cors allows configured website origin and rejects unauthorized origins', function (): void {
    $preflight = $this->withHeaders([
        'Origin' => 'http://localhost:3000',
        'Access-Control-Request-Method' => 'GET',
    ])->options('/api/v1/health');

    $preflight->assertStatus(204)
        ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000');

    expect($preflight->headers->get('Access-Control-Allow-Credentials'))->toBeNull();

    $allowed = $this->withHeaders([
        'Origin' => 'http://localhost:3000',
    ])->get('/api/v1/health');

    $allowed->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000');

    $blocked = $this->withHeaders([
        'Origin' => 'https://unauthorized.example.com',
    ])->get('/api/v1/health');

    $blocked->assertOk();
    expect($blocked->headers->get('Access-Control-Allow-Origin'))
        ->not->toBe('https://unauthorized.example.com')
        ->not->toBe('*');

    foreach ([
        'https://i2nd.store',
        'https://www.i2nd.store',
        'https://catalog.i2nd.store',
        'http://localhost',
        'http://localhost:5173',
        'http://127.0.0.1:3000',
    ] as $allowedOrigin) {
        $this->withHeaders([
            'Origin' => $allowedOrigin,
            'Access-Control-Request-Method' => 'GET',
        ])->options('/api/v1/health')
            ->assertStatus(204)
            ->assertHeader('Access-Control-Allow-Origin', $allowedOrigin);

        $this->withHeaders([
            'Origin' => $allowedOrigin,
        ])->get('/api/v1/health')
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', $allowedOrigin);
    }

    foreach (['https://noti2nd.store', 'https://i2nd.store.evil.com', 'http://localhost.evil.com'] as $spoofedOrigin) {
        $spoofed = $this->withHeaders([
            'Origin' => $spoofedOrigin,
        ])->get('/api/v1/health');

        $spoofed->assertOk();
        expect($spoofed->headers->get('Access-Control-Allow-Origin'))->toBeNull();
    }
});

test('public api rate limiter returns standardized 429 response with retry header', function (): void {
    config()->set('public_api.rate_limits.general', 2);

    $this->get('/api/v1/health')->assertOk();
    $this->get('/api/v1/health')->assertOk();

    $throttled = $this->get('/api/v1/health');

    $throttled->assertStatus(429)
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Too many requests')
        ->assertJsonPath('data', null);

    expect($throttled->headers->has('Retry-After'))->toBeTrue();
});
