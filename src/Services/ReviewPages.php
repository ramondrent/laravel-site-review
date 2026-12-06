<?php

namespace RamonDrent\SiteReview\Services;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ReviewPages
{
    /** @var list<string> */
    private const IGNORED_PREFIXES = [
        '_ignition',
        '_debugbar',
        'sanctum',
        'telescope',
        'horizon',
        'livewire',
        'pulse',
        'up',
        'storage',
        'broadcasting',
        'api',
        'vendor',
        'filament',
        'flux',
    ];

    /**
     * Normalized map of configured patterns/paths => optional human label.
     *
     * @return array<string, string|null>
     */
    public function configured(): array
    {
        $raw = (array) config('site-review.pages', ['*']);
        $normalized = [];

        foreach ($raw as $key => $value) {
            if (is_int($key)) {
                $normalized[(string) $value] = null;
            } else {
                $normalized[(string) $key] = is_string($value) ? $value : null;
            }
        }

        return $normalized ?: ['*' => null];
    }

    /**
     * @return array<string, string>
     */
    public function labels(): array
    {
        return array_filter($this->configured(), fn ($label) => is_string($label) && $label !== '');
    }

    public function labelFor(string $path): string
    {
        $labels = $this->labels();
        if (isset($labels[$path])) {
            return $labels[$path];
        }

        if ($path === '/') {
            return 'Home';
        }

        $segments = array_values(array_filter(explode('/', trim($path, '/'))));
        if ($segments === []) {
            return 'Home';
        }

        return implode(' / ', array_map(
            fn (string $segment) => Str::headline(str_replace(['-', '_'], ' ', $segment)),
            $segments,
        ));
    }

    /**
     * Discover all reviewable concrete page paths from config, static GET routes,
     * and pages that already have review activity (comments, changes, sessions).
     *
     * @return list<string>
     */
    public function discover(?string $currentPage = null): array
    {
        $ordered = [];
        $seen = [];

        $add = function (?string $path) use (&$ordered, &$seen): void {
            if (! is_string($path) || $path === '') {
                return;
            }
            $normalized = $path === '/' ? '/' : '/'.trim($path, '/');
            if (isset($seen[$normalized]) || ! $this->allows($normalized)) {
                return;
            }
            $seen[$normalized] = true;
            $ordered[] = $normalized;
        };

        // 1. Explicitly configured concrete paths keep their declared order.
        foreach (array_keys($this->configured()) as $pattern) {
            if ($pattern !== '*' && ! str_contains($pattern, '*')) {
                $add($pattern);
            }
        }

        // 2. Always prefer home first if allowed and not already added.
        if (! isset($seen['/']) && $this->allows('/')) {
            array_unshift($ordered, '/');
            $seen['/'] = true;
        }

        // 3. Auto-discover static GET web routes registered in Laravel.
        $reviewPrefix = trim((string) config('site-review.route_prefix', 'review'), '/');
        $routePaths = [];

        try {
            foreach (Route::getRoutes()->getRoutes() as $route) {
                $methods = $route->methods();
                if (! in_array('GET', $methods, true)) {
                    continue;
                }

                $uri = ltrim($route->uri(), '/');
                if (str_contains($uri, '{')) {
                    continue;
                }

                $name = (string) ($route->getName() ?? '');
                if ($name !== '' && str_starts_with($name, 'site-review.')) {
                    continue;
                }

                $firstSegment = $uri === '' ? '' : explode('/', $uri)[0];
                if ($firstSegment !== '') {
                    if ($firstSegment === $reviewPrefix || in_array($firstSegment, self::IGNORED_PREFIXES, true)) {
                        continue;
                    }
                    if (str_starts_with($firstSegment, '_')) {
                        continue;
                    }
                }

                $middlewares = $route->gatherMiddleware();
                if (in_array('api', $middlewares, true)) {
                    continue;
                }
                if ($middlewares !== [] && ! in_array('web', $middlewares, true)) {
                    $hasWebGroup = false;
                    foreach ($middlewares as $mw) {
                        if (is_string($mw) && (str_contains($mw, 'StartSession') || str_contains($mw, 'web'))) {
                            $hasWebGroup = true;
                            break;
                        }
                    }
                    if (! $hasWebGroup) {
                        continue;
                    }
                }

                $path = $uri === '' ? '/' : '/'.$uri;
                if ($this->allows($path)) {
                    $routePaths[] = $path;
                }
            }
        } catch (\Throwable) {
            // Route collection unavailable in isolated contexts.
        }

        sort($routePaths);
        foreach ($routePaths as $path) {
            $add($path);
        }

        // 4. Include dynamic pages that already have comments, edits, or active sessions.
        $activityPaths = [];
        try {
            if (Schema::hasTable('feedback_notes')) {
                foreach (DB::table('feedback_notes')->whereNull('deleted_at')->distinct()->pluck('page') as $p) {
                    $activityPaths[] = (string) $p;
                }
            }
            if (Schema::hasTable('review_changes')) {
                foreach (DB::table('review_changes')->where('page', '!=', '*')->distinct()->pluck('page') as $p) {
                    $activityPaths[] = (string) $p;
                }
            }
            if (Schema::hasTable('review_sessions')) {
                foreach (DB::table('review_sessions')->whereNull('ended_at')->where('expires_at', '>', now())->distinct()->pluck('page') as $p) {
                    $activityPaths[] = (string) $p;
                }
            }
        } catch (\Throwable) {
            // Database may not be migrated yet.
        }

        sort($activityPaths);
        foreach ($activityPaths as $path) {
            $add($path);
        }

        // 5. Ensure current page is always present.
        if ($currentPage !== null) {
            $add($currentPage);
        }

        return $ordered;
    }

    public function isValidPath(mixed $value): bool
    {
        if (! is_string($value) || $value === '' || strlen($value) > 255) {
            return false;
        }

        if (! preg_match('/^\/(?!\/)[a-zA-Z0-9\/_\-\.]*$/', $value)) {
            return false;
        }

        if (str_contains($value, '..')) {
            return false;
        }

        $prefix = '/'.trim((string) config('site-review.route_prefix', 'review'), '/');
        if ($prefix !== '/' && ($value === $prefix || str_starts_with($value, $prefix.'/'))) {
            return false;
        }

        return true;
    }

    public function allows(mixed $page): bool
    {
        if (! $this->isValidPath($page)) {
            return false;
        }

        $configured = array_keys($this->configured());
        if (in_array('*', $configured, true)) {
            return true;
        }

        foreach ($configured as $pattern) {
            if ($pattern === $page || (str_contains($pattern, '*') && Str::is($pattern, $page))) {
                return true;
            }
        }

        return false;
    }

    public function rules(bool $nullable = false): array
    {
        return [
            $nullable ? 'nullable' : 'required',
            'string',
            'max:255',
            function (string $attribute, mixed $value, Closure $fail): void {
                if (! $this->allows($value)) {
                    $fail(__('validation.in', ['attribute' => $attribute]));
                }
            },
        ];
    }

    public function roomForPage(string $page): ?string
    {
        if (! $this->allows($page)) {
            return null;
        }

        if ($page === '/') {
            return 'home';
        }

        $slug = trim(str_replace('/', '.', $page), '.');
        $sanitized = preg_replace('/[^a-zA-Z0-9_\-.]/', '-', $slug) ?: 'page';

        return strlen($sanitized) <= 100
            ? $sanitized
            : substr($sanitized, 0, 80).'.'.substr(hash('sha256', $page), 0, 16);
    }

    public function allowsChannel(string $channelName): bool
    {
        $prefix = 'presence-review-cursors.';
        if (! str_starts_with($channelName, $prefix)) {
            return false;
        }

        $room = substr($channelName, strlen($prefix));
        if (! preg_match('/^[a-zA-Z0-9_\-.]{1,120}$/', $room)) {
            return false;
        }

        $configured = array_keys($this->configured());
        foreach ($configured as $pattern) {
            if ($pattern === '*' || str_contains($pattern, '*')) {
                return true;
            }
        }

        $allowedRooms = array_filter(array_map(fn (string $page) => $this->roomForPage($page), $configured));

        return in_array($room, $allowedRooms, true);
    }
}
