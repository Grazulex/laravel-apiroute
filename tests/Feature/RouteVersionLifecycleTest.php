<?php

declare(strict_types=1);

use Grazulex\ApiRoute\Facades\ApiRoute;
use Illuminate\Support\Facades\Route;

/*
 * Under the header, query and accept strategies the requested version is a
 * client choice that may differ from the version owning the matched route.
 * Lifecycle rules must apply to the version that owns the route as well.
 */

function registerSunsetLegacyAndCurrentVersions(): void
{
    ApiRoute::version('v1', function (): void {
        Route::get('legacy', fn () => response()->json(['served_by' => 'v1-legacy']));
    })->sunset('2020-01-01');

    ApiRoute::version('v2', function (): void {
        Route::get('users', fn () => response()->json(['served_by' => 'v2']));
    });
}

test('header strategy: a route owned by a sunset version is rejected whatever the requested version', function (): void {
    config(['apiroute.strategy' => 'header']);
    registerSunsetLegacyAndCurrentVersions();

    $this->get('/api/legacy', ['X-API-Version' => 'v1'])->assertStatus(410);
    $this->get('/api/legacy')->assertStatus(410)->assertJson(['error' => 'api_version_sunset']);
    $this->get('/api/legacy', ['X-API-Version' => 'v2'])->assertStatus(410);
    $this->get('/api/users', ['X-API-Version' => 'v2'])->assertOk();
});

test('query strategy: a route owned by a sunset version is rejected', function (): void {
    config(['apiroute.strategy' => 'query']);
    registerSunsetLegacyAndCurrentVersions();

    $this->get('/api/legacy?api_version=v2')->assertStatus(410);
    $this->get('/api/users?api_version=v2')->assertOk();
});

test('accept strategy: a route owned by a sunset version is rejected', function (): void {
    config(['apiroute.strategy' => 'accept']);
    registerSunsetLegacyAndCurrentVersions();

    $this->get('/api/legacy', ['Accept' => 'application/vnd.api.v2+json'])->assertStatus(410);
    $this->get('/api/users', ['Accept' => 'application/vnd.api.v2+json'])->assertOk();
});

test('uri strategy: a sunset version whose name is not detected in the path is rejected', function (): void {
    ApiRoute::version('v1.1', function (): void {
        Route::get('users', fn () => response()->json(['served_by' => 'v1.1']));
    })->sunset('2020-01-01');

    ApiRoute::version('v2', function (): void {
        Route::get('users', fn () => response()->json(['served_by' => 'v2']));
    });

    $this->get('/api/v1.1/users')->assertStatus(410);
    $this->get('/api/v2/users')->assertOk();
});

test('sunset routes are still served when the sunset action is not reject', function (): void {
    config(['apiroute.strategy' => 'header', 'apiroute.sunset.action' => 'warn']);
    registerSunsetLegacyAndCurrentVersions();

    $this->get('/api/legacy', ['X-API-Version' => 'v2'])->assertOk();
});

test('header strategy: switching the version header does not escape the limit of the route version', function (): void {
    config(['apiroute.strategy' => 'header']);

    ApiRoute::version('v1', function (): void {
        Route::get('search', fn () => response()->json(['served_by' => 'v1']));
    })->deprecated('2025-01-01');

    ApiRoute::version('v2', function (): void {
        Route::get('search', fn () => response()->json(['served_by' => 'v2']));
    })->rateLimit(2);

    $this->get('/api/search', ['X-API-Version' => 'v2'])->assertOk();
    $this->get('/api/search', ['X-API-Version' => 'v1'])->assertOk()->assertHeader('X-RateLimit-Limit', '2');
    $this->get('/api/search', ['X-API-Version' => 'v1'])->assertStatus(429);
    $this->get('/api/search', ['X-API-Version' => 'v2'])->assertStatus(429);
});

test('header strategy: the limit of the requested version still applies', function (): void {
    config(['apiroute.strategy' => 'header']);

    ApiRoute::version('v1', function (): void {
        Route::get('search', fn () => response()->json(['served_by' => 'v1']));
    })->deprecated('2025-01-01')->rateLimit(1);

    ApiRoute::version('v2', function (): void {
        Route::get('search', fn () => response()->json(['served_by' => 'v2']));
    })->rateLimit(5);

    $this->get('/api/search', ['X-API-Version' => 'v1'])->assertOk()
        ->assertHeader('X-RateLimit-Limit', '1')
        ->assertHeader('X-RateLimit-Remaining', '0');
    $this->get('/api/search', ['X-API-Version' => 'v1'])->assertStatus(429);
    $this->get('/api/search', ['X-API-Version' => 'v2'])->assertOk()
        ->assertHeader('X-RateLimit-Limit', '5')
        ->assertHeader('X-RateLimit-Remaining', '3');
});
