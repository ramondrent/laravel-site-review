<?php

namespace RamonDrent\SiteReview\Services;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Lang;

class SiteReview
{
    /** @var array<string, string> */
    private static array $assetVersions = [];

    /** @var (Closure(Request): (?string))|null */
    private static ?Closure $authResolver = null;

    /**
     * Register a custom callback to automatically authenticate reviewers
     * (for example, logged-in admins or team members). Return the reviewer's
     * display name string to sign them in automatically, or null otherwise.
     *
     * @param  (Closure(Request): (?string))|null  $resolver
     */
    public static function authenticateUsing(?Closure $resolver): void
    {
        self::$authResolver = $resolver;
    }

    public function hasAutoAuth(): bool
    {
        return self::$authResolver !== null || $this->authGuard() !== null;
    }

    public function authGuard(): ?string
    {
        $guard = config('site-review.auth_guard');

        return is_string($guard) && trim($guard) !== '' ? trim($guard) : null;
    }

    public function resolveAuthenticatedName(Request $request): ?string
    {
        if (self::$authResolver !== null) {
            $name = (self::$authResolver)($request);
            if (is_string($name) && trim($name) !== '') {
                return mb_substr(trim($name), 0, 100);
            }

            return null;
        }

        $guard = $this->authGuard();
        if ($guard === null) {
            return null;
        }

        try {
            $user = Auth::guard($guard)->user();
        } catch (\Throwable) {
            return null;
        }

        if (! $user) {
            return null;
        }

        $candidate = $user->name ?? $user->full_name ?? $user->email ?? null;
        if (! is_string($candidate) || trim($candidate) === '') {
            return null;
        }

        return mb_substr(trim($candidate), 0, 100);
    }

    public function assetVersion(string $file): string
    {
        if (isset(self::$assetVersions[$file])) {
            return self::$assetVersions[$file];
        }

        $path = dirname(__DIR__, 2).'/dist/'.$file;

        return self::$assetVersions[$file] = is_file($path)
            ? substr((string) md5_file($path), 0, 12)
            : '1';
    }

    public function enabled(): bool
    {
        return (bool) config('site-review.enabled', false);
    }

    public function autoInject(): bool
    {
        return (bool) config('site-review.auto_inject', true);
    }

    public function launcherMode(): string
    {
        $mode = strtolower((string) config('site-review.launcher', 'hidden'));

        return in_array($mode, ['always', 'hidden'], true) ? $mode : 'hidden';
    }

    public function showsGuestLauncher(): bool
    {
        return $this->launcherMode() === 'always';
    }

    public function isPreviewRequest(Request $request): bool
    {
        return $request->query('__review_preview') === '1';
    }

    public function locale(): string
    {
        $configured = config('site-review.locale') ?: app()->getLocale();
        $normalized = strtolower(strtok((string) $configured, '-_') ?: 'en');

        if (in_array($normalized, ['en', 'nl'], true)) {
            return $normalized;
        }

        if (Lang::hasForLocale('site-review::review.ui.unlock_button', $normalized)) {
            return $normalized;
        }

        return 'en';
    }

    public function trans(string $key, array $replace = []): string
    {
        return __('site-review::review.'.$key, $replace, $this->locale());
    }

    public function frontendConfig(ReviewPages $pages): array
    {
        $locale = $this->locale();
        $jsTranslations = __('site-review::review.js', [], $locale);

        return [
            'locale' => $locale,
            'i18n' => is_array($jsTranslations) ? $jsTranslations : [],
            'pages' => $pages->labels(),
            'sharedKeyPrefixes' => array_values((array) config('site-review.shared_key_prefixes', [])),
            'captureTargets' => array_values((array) config('site-review.capture_targets', [])),
            'captureAttributes' => array_values((array) config('site-review.capture_attributes', ['copy-key', 'review-target', 'testid'])),
        ];
    }
}
