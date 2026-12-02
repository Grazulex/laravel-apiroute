<?php

declare(strict_types=1);

use Grazulex\ApiRoute\ApiRouteManager;
use Grazulex\ApiRoute\Facades\ApiRoute;
use Illuminate\Support\Facades\Route;

test('middleware added fluently after the version is declared is applied', function (): void {
    ApiRoute::version('v2', function (): void {
        Route::get('me', fn () => response()->json(['secret' => 'account data']));
    })->middleware(['auth']);

    $this->getJson('/api/v2/me')->assertUnauthorized();
});

test('a single fluent middleware string is applied', function (): void {
    ApiRoute::version('v2', function (): void {
        Route::get('me', fn () => response()->json(['ok' => true]));
    })->middleware('auth');

    $this->getJson('/api/v2/me')->assertUnauthorized();
});

test('fluent middleware only applies to the routes of its own version', function (): void {
    ApiRoute::version('v1', function (): void {
        Route::get('me', fn () => response()->json(['version' => 'v1']));
    });

    ApiRoute::version('v2', function (): void {
        Route::get('me', fn () => response()->json(['version' => 'v2']));
    })->middleware(['auth']);

    $this->getJson('/api/v1/me')->assertOk()->assertJson(['version' => 'v1']);
    $this->getJson('/api/v2/me')->assertUnauthorized();
});

test('fluent middleware is not duplicated on the routes', function (): void {
    ApiRoute::version('v2', function (): void {
        Route::get('me', fn () => response()->json(['ok' => true]));
    })->middleware(['auth'])->middleware(['auth']);

    $route = collect(Route::getRoutes()->getRoutes())->first(fn ($route): bool => $route->uri() === 'api/v2/me');

    expect(array_count_values($route->middleware())['auth'])->toBe(1);
});

test('routes carry the name of the version that registered them', function (): void {
    ApiRoute::version('v2', function (): void {
        Route::get('me', fn () => response()->json(['ok' => true]));
    });

    $route = collect(Route::getRoutes()->getRoutes())->first(fn ($route): bool => $route->uri() === 'api/v2/me');

    expect($route->getAction(ApiRouteManager::ROUTE_VERSION_KEY))->toBe('v2');
});

test('config-based version middleware keeps working', function (): void {
    config(['apiroute.versions' => [
        'v2' => ['routes' => __DIR__ . '/../fixtures/v1-routes.php', 'middleware' => ['auth']],
    ]]);

    $manager = app(ApiRouteManager::class);
    $manager->reset();
    $manager->boot();

    $this->getJson('/api/v2/test')->assertUnauthorized();
});
