<?php

declare(strict_types=1);

use Grazulex\ApiRoute\Facades\ApiRoute;
use Illuminate\Support\Facades\Route;

test('adds version header to response', function (): void {
    ApiRoute::version('v1', function (): void {
        Route::get('test', fn () => response()->json(['ok' => true]));
    });

    $response = $this->get('/api/v1/test');

    $response->assertOk();
    $response->assertHeader('X-API-Version', 'v1');
});

test('adds status header to response', function (): void {
    ApiRoute::version('v1', function (): void {
        Route::get('test', fn () => response()->json(['ok' => true]));
    })->current();

    $response = $this->get('/api/v1/test');

    $response->assertOk();
    $response->assertHeader('X-API-Version-Status', 'active');
});

test('adds deprecation header for deprecated version', function (): void {
    ApiRoute::version('v1', function (): void {
        Route::get('test', fn () => response()->json(['ok' => true]));
    })->deprecated('2025-06-01');

    $response = $this->get('/api/v1/test');

    $response->assertOk();
    $response->assertHeader('Deprecation');
    $response->assertHeader('X-API-Version-Status', 'deprecated');
});

test('adds sunset header when sunset date is set', function (): void {
    ApiRoute::version('v1', function (): void {
        Route::get('test', fn () => response()->json(['ok' => true]));
    })->deprecated('2025-06-01')->sunset('2099-12-01');

    $response = $this->get('/api/v1/test');

    $response->assertOk();
    $response->assertHeader('Sunset');
});

test('adds link header for successor version', function (): void {
    ApiRoute::version('v1', function (): void {
        Route::get('test', fn () => response()->json(['ok' => true]));
    })->deprecated('2025-06-01')->setSuccessor('v2');

    $response = $this->get('/api/v1/test');

    $response->assertOk();
    $response->assertHeader('Link');
    expect($response->headers->get('Link'))->toContain('successor-version');
});

test('headers can be disabled', function (): void {
    config(['apiroute.headers.enabled' => false]);

    ApiRoute::version('v1', function (): void {
        Route::get('test', fn () => response()->json(['ok' => true]));
    })->deprecated('2025-06-01');

    $response = $this->get('/api/v1/test');

    $response->assertOk();
    expect($response->headers->has('X-API-Version'))->toBeFalse();
    expect($response->headers->has('Deprecation'))->toBeFalse();
});

test('successor link stays on the application host whatever the request path', function (): void {
    config(['apiroute.strategies.uri.prefix' => '']);

    ApiRoute::version('v1', function (): void {
        Route::get('users', fn () => response()->json(['ok' => true]));
    })->deprecated('2025-01-01')->setSuccessor('v2');

    ApiRoute::version('v2', function (): void {
        Route::get('users', fn () => response()->json(['ok' => true]));
    });

    $response = $this->call('GET', 'http://localhost/https://evil.example/v1');

    expect($response->headers->get('Link'))->toBe('<http://localhost/https://evil.example/v2>; rel="successor-version"');

    $this->get('/v1/users')->assertHeader('Link', '<http://localhost/v2/users>; rel="successor-version"');
});
