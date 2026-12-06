<?php

namespace RamonDrent\SiteReview\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;
use Symfony\Component\HttpFoundation\Cookie as HttpCookie;

class ReviewAccess
{
    public const COOKIE = 'review_grant';

    public const AUTO_AUTH_OPT_OUT_KEY = 'site_review_auto_auth_opt_out';

    public function __construct(private SiteReview $review) {}

    public function hasPassword(): bool
    {
        return (string) config('site-review.password_hash') !== '';
    }

    public function configured(): bool
    {
        return $this->review->enabled() && ($this->hasPassword() || $this->review->hasAutoAuth());
    }

    public function fingerprint(): string
    {
        return hash_hmac('sha256', (string) config('site-review.password_hash'), (string) config('app.key'));
    }

    public function autoAuthFingerprint(): string
    {
        return hash_hmac('sha256', 'site-review:auto-auth', (string) config('app.key'));
    }

    public function inviteToken(): string
    {
        return substr($this->fingerprint(), 0, 16);
    }

    public function isValidInviteToken(?string $token): bool
    {
        return $this->hasPassword()
            && is_string($token)
            && $token !== ''
            && hash_equals($this->inviteToken(), $token);
    }

    /**
     * @return list<string>
     */
    public function validFingerprints(): array
    {
        $fingerprints = [];
        if ($this->hasPassword()) {
            $fingerprints[] = $this->fingerprint();
        }
        if ($this->review->hasAutoAuth()) {
            $fingerprints[] = $this->autoAuthFingerprint();
        }

        return $fingerprints;
    }

    public function sessionId(Request $request): ?string
    {
        if ($request->hasSession() && $request->session()->exists('review_session_id')) {
            $id = $request->session()->get('review_session_id');

            return is_string($id) && $id !== '' ? $id : null;
        }

        $cookie = $request->cookie(self::COOKIE);

        return is_string($cookie) && $cookie !== '' ? $cookie : null;
    }

    public function current(Request $request): ?stdClass
    {
        if (! $this->configured()) {
            return null;
        }

        if ($request->attributes->has('site-review.current-checked')) {
            return $request->attributes->get('site-review.current-session');
        }

        $id = $this->sessionId($request);
        $validFingerprints = $this->validFingerprints();
        $session = null;

        if ($id && $validFingerprints !== []) {
            try {
                $session = DB::table('review_sessions')
                    ->where('id', $id)
                    ->whereIn('credential_fingerprint', $validFingerprints)
                    ->whereNull('ended_at')
                    ->where('expires_at', '>', now())
                    ->first();
            } catch (\Throwable) {
                $session = null;
            }
        }

        if (! $session) {
            $session = $this->attemptAutoAuthenticate($request);
        }

        if (! $session) {
            $request->attributes->set('site-review.current-checked', true);
            $request->attributes->set('site-review.current-session', null);

            return null;
        }

        if ($request->hasSession() && $request->session()->get('review_session_id') !== $session->id) {
            $request->session()->put('review_session_id', $session->id);
        }

        $minutes = (int) config('site-review.access_minutes', 43200);
        if ($minutes > 60 && Carbon::parse($session->expires_at)->lessThan(now()->addMinutes($minutes - 60))) {
            $expiresAt = now()->addMinutes($minutes);
            DB::table('review_sessions')->where('id', $session->id)->update(['expires_at' => $expiresAt]);
            $session->expires_at = $expiresAt->toDateTimeString();
            Cookie::queue($this->makeCookie($session->id));
        }

        $request->attributes->set('site-review.current-checked', true);
        $request->attributes->set('site-review.current-session', $session);

        return $session;
    }

    private function attemptAutoAuthenticate(Request $request): ?stdClass
    {
        if (! $this->review->hasAutoAuth()) {
            return null;
        }

        if ($request->hasSession() && $request->session()->get(self::AUTO_AUTH_OPT_OUT_KEY) === true) {
            return null;
        }

        $name = $this->review->resolveAuthenticatedName($request);
        if ($name === null) {
            return null;
        }

        $page = $request->getPathInfo();
        $pages = app(ReviewPages::class);
        if (! $pages->allows($page)) {
            $page = '/';
        }

        try {
            $id = $this->createSession($request, $name, $page, $this->autoAuthFingerprint(), regenerateSession: false);

            return DB::table('review_sessions')->where('id', $id)->first();
        } catch (\Throwable) {
            return null;
        }
    }

    public function createSession(
        Request $request,
        string $name,
        string $page,
        ?string $fingerprint = null,
        bool $regenerateSession = true,
    ): string {
        $id = (string) Str::uuid();
        $previousId = $this->sessionId($request);
        $resolvedFingerprint = $fingerprint ?? $this->fingerprint();

        DB::transaction(function () use ($previousId, $resolvedFingerprint, $name, $page, $id) {
            if ($previousId) {
                DB::table('review_sessions')->where('id', $previousId)->whereNull('ended_at')->update(['ended_at' => now()]);
            }
            DB::table('review_sessions')->insert([
                'id' => $id,
                'name' => $name,
                'credential_fingerprint' => $resolvedFingerprint,
                'page' => $page,
                'first_seen_at' => now(),
                'last_seen_at' => now(),
                'expires_at' => now()->addMinutes((int) config('site-review.access_minutes', 43200)),
            ]);
            // Presence is operational context, not a permanent browsing history.
            DB::table('review_sessions')->where('last_seen_at', '<', now()->subDays(30))->delete();
        });

        if ($request->hasSession()) {
            if ($regenerateSession) {
                $request->session()->regenerate(true);
            }
            $request->session()->forget(self::AUTO_AUTH_OPT_OUT_KEY);
            $request->session()->put('review_session_id', $id);
        }

        $this->flushRequestCache($request);
        Cookie::unqueue(self::COOKIE);
        Cookie::queue($this->makeCookie($id));

        return $id;
    }

    public function flushRequestCache(?Request $request = null): void
    {
        $target = $request ?? request();
        $target->attributes->remove('site-review.current-checked');
        $target->attributes->remove('site-review.current-session');
    }

    public function makeCookie(string $id): HttpCookie
    {
        return cookie(
            self::COOKIE,
            $id,
            (int) config('site-review.access_minutes', 43200),
            config('session.path', '/'),
            config('session.domain'),
            config('session.secure'),
            true,
            false,
            config('session.same_site', 'lax'),
        );
    }

    public function forgetCookie(): HttpCookie
    {
        return Cookie::forget(self::COOKIE, config('session.path', '/'), config('session.domain'));
    }
}
