<?php

declare(strict_types=1);

namespace Grazulex\ApiRoute\Middleware;

use Closure;
use Grazulex\ApiRoute\ApiRouteManager;
use Grazulex\ApiRoute\VersionDefinition;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RateLimitApiVersion
{
    private readonly ApiRouteManager $manager;

    public function __construct(
        private readonly RateLimiter $limiter,
        ?ApiRouteManager $manager = null
    ) {
        $this->manager = $manager ?? app(ApiRouteManager::class);
    }

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var array<string, array{key: string, max: int}> $limits */
        $limits = [];

        // Limit of the requested version, and of the version owning the
        // matched route: the requested version is chosen by the client and,
        // under the header/query/accept strategies, switching it must not
        // escape the limit of the code that actually runs.
        foreach ([$request->attributes->get('api_version_definition'), $this->manager->routeVersion($request)] as $version) {
            if (! $version instanceof VersionDefinition || isset($limits[$version->name()])) {
                continue;
            }

            $maxAttempts = $version->rateLimit_();

            if ($maxAttempts === null) {
                continue;
            }

            $limits[$version->name()] = [
                'key' => $this->resolveRequestSignature($request, $version),
                'max' => $maxAttempts,
            ];
        }

        if ($limits === []) {
            return $next($request);
        }

        foreach ($limits as $limit) {
            if ($this->limiter->tooManyAttempts($limit['key'], $limit['max'])) {
                $retryAfter = $this->limiter->availableIn($limit['key']);

                throw new ThrottleRequestsException(
                    message: 'Too Many Attempts.',
                    headers: $this->getHeaders($limit['max'], 0, $retryAfter)
                );
            }
        }

        foreach ($limits as $limit) {
            $this->limiter->hit($limit['key'], 60);
        }

        $response = $next($request);

        // Report the most restrictive limit
        $reported = null;
        $remaining = PHP_INT_MAX;

        foreach ($limits as $limit) {
            $left = $this->calculateRemainingAttempts($limit['key'], $limit['max']);

            if ($reported === null || $left < $remaining) {
                $reported = $limit;
                $remaining = $left;
            }
        }

        /** @var array{key: string, max: int} $reported */
        return $this->addHeaders($response, $reported['max'], $remaining);
    }

    private function resolveRequestSignature(Request $request, VersionDefinition $version): string
    {
        $identifier = $request->user()?->getAuthIdentifier()
            ?? $request->ip()
            ?? 'unknown';

        return 'apiroute:' . $version->name() . ':' . sha1((string) $identifier);
    }

    private function calculateRemainingAttempts(string $key, int $maxAttempts): int
    {
        $remaining = $maxAttempts - $this->limiter->attempts($key);

        return max(0, $remaining);
    }

    /**
     * @return array<string, int|string>
     */
    private function getHeaders(int $maxAttempts, int $remainingAttempts, ?int $retryAfter = null): array
    {
        $headers = [
            'X-RateLimit-Limit' => $maxAttempts,
            'X-RateLimit-Remaining' => $remainingAttempts,
        ];

        if ($retryAfter !== null) {
            $headers['Retry-After'] = $retryAfter;
            $headers['X-RateLimit-Reset'] = time() + $retryAfter;
        }

        return $headers;
    }

    private function addHeaders(Response $response, int $maxAttempts, int $remainingAttempts): Response
    {
        $response->headers->add($this->getHeaders($maxAttempts, $remainingAttempts));

        return $response;
    }
}
