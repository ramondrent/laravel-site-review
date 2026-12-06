<?php

namespace RamonDrent\SiteReview\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RamonDrent\SiteReview\Services\ReviewAccess;
use RamonDrent\SiteReview\Services\ReviewPages;
use RamonDrent\SiteReview\Services\SiteReview;

class ReviewAccessController extends Controller
{
    public function showLogin(Request $request, ReviewAccess $access, ReviewPages $pages, SiteReview $review): View|RedirectResponse
    {
        abort_unless($review->enabled(), 404);
        abort_unless($access->configured(), 503, $review->trans('errors.not_configured'));

        $redirect = $this->safeRedirect($request->query('redirect', $request->query('page', '/')), $pages);

        if ($access->current($request)) {
            return redirect()->to($redirect);
        }

        return view('site-review::login', [
            'review' => $review,
            'isInvite' => false,
            'redirect' => $redirect,
            'prefillName' => is_string($request->query('name')) ? trim($request->query('name')) : '',
            'formAction' => route('site-review.login.submit', [], false),
            'hasPassword' => $access->hasPassword(),
        ]);
    }

    public function showInvite(Request $request, ReviewAccess $access, ReviewPages $pages, SiteReview $review): View|RedirectResponse
    {
        abort_unless($review->enabled(), 404);
        abort_unless($access->configured(), 503, $review->trans('errors.not_configured'));

        $redirect = $this->safeRedirect($request->query('page', '/'), $pages);

        if ($access->current($request)) {
            return redirect()->to($redirect);
        }

        $valid = $request->hasValidSignature() && $access->isValidInviteToken($request->query('fp'));
        if (! $valid) {
            return view('site-review::login', [
                'review' => $review,
                'isInvite' => false,
                'inviteExpired' => true,
                'redirect' => $redirect,
                'prefillName' => is_string($request->query('name')) ? trim($request->query('name')) : '',
                'formAction' => route('site-review.login.submit', [], false),
                'hasPassword' => $access->hasPassword(),
            ]);
        }

        return view('site-review::login', [
            'review' => $review,
            'isInvite' => true,
            'inviteExpired' => false,
            'redirect' => $redirect,
            'prefillName' => is_string($request->query('name')) ? trim($request->query('name')) : '',
            'formAction' => $request->getRequestUri(),
            'hasPassword' => $access->hasPassword(),
        ]);
    }

    public function acceptInvite(Request $request, ReviewAccess $access, ReviewPages $pages, SiteReview $review): JsonResponse|RedirectResponse
    {
        abort_unless($review->enabled(), 404);
        abort_unless($access->configured(), 503, $review->trans('errors.not_configured'));

        $valid = $request->hasValidSignature() && $access->isValidInviteToken($request->query('fp'));
        if (! $valid) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $review->trans('errors.invite_invalid')], 403)->header('Cache-Control', 'no-store');
            }

            return redirect()->route('site-review.login')->withErrors(['invite' => $review->trans('errors.invite_invalid')]);
        }

        $request->merge(['name' => is_string($request->input('name')) ? trim($request->input('name')) : $request->input('name')]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'page' => $pages->rules(nullable: true),
        ], [
            'name.required' => $review->trans('validation.name_required'),
            'name.max' => $review->trans('validation.name_max'),
        ]);

        $redirect = $this->safeRedirect($data['page'] ?? $request->query('page', '/'), $pages);
        $id = $access->createSession($request, $data['name'], $redirect);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $review->trans('messages.unlocked'),
                'redirect' => $redirect,
            ])
                ->withCookie($access->makeCookie($id))
                ->header('Cache-Control', 'no-store');
        }

        return redirect()->to($redirect)->withCookie($access->makeCookie($id));
    }

    public function login(Request $request, ReviewAccess $access, ReviewPages $pages, SiteReview $review): RedirectResponse
    {
        abort_unless($review->enabled(), 404);
        abort_unless($access->configured(), 503, $review->trans('errors.not_configured'));

        $request->merge(['name' => is_string($request->input('name')) ? trim($request->input('name')) : $request->input('name')]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:256'],
            'page' => $pages->rules(nullable: true),
        ], [
            'name.required' => $review->trans('validation.name_required'),
            'name.max' => $review->trans('validation.name_max'),
            'password.required' => $review->trans('validation.password_required'),
            'password.max' => $review->trans('validation.password_max'),
        ]);

        if (! $access->hasPassword() || ! Hash::check($data['password'], (string) config('site-review.password_hash'))) {
            return back()->withInput($request->only('name', 'page'))->withErrors(['password' => $review->trans('errors.wrong_password')]);
        }

        $redirect = $this->safeRedirect($data['page'] ?? '/', $pages);
        $id = $access->createSession($request, $data['name'], $redirect);

        return redirect()->to($redirect)->withCookie($access->makeCookie($id));
    }

    public function unlock(Request $request, ReviewAccess $access, ReviewPages $pages, SiteReview $review): JsonResponse
    {
        abort_unless($review->enabled(), 404);
        abort_unless($access->configured(), 503, $review->trans('errors.not_configured'));

        $request->merge(['name' => is_string($request->input('name')) ? trim($request->input('name')) : $request->input('name')]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:256'],
            'page' => $pages->rules(),
        ], [
            'name.required' => $review->trans('validation.name_required'),
            'name.max' => $review->trans('validation.name_max'),
            'password.required' => $review->trans('validation.password_required'),
            'password.max' => $review->trans('validation.password_max'),
        ]);

        if (! $access->hasPassword() || ! Hash::check($data['password'], (string) config('site-review.password_hash'))) {
            return response()->json(['message' => $review->trans('errors.wrong_password')], 422)->header('Cache-Control', 'no-store');
        }

        $id = $access->createSession($request, $data['name'], $data['page']);

        return response()->json([
            'message' => $review->trans('messages.unlocked'),
            'redirect' => $data['page'],
        ])
            ->withCookie($access->makeCookie($id))
            ->header('Cache-Control', 'no-store');
    }

    public function lock(Request $request, ReviewAccess $access, SiteReview $review): JsonResponse
    {
        if ($id = $access->sessionId($request)) {
            DB::table('review_sessions')->where('id', $id)->whereNull('ended_at')->update(['ended_at' => now()]);
        }
        $request->session()->forget('review_session_id');
        if ($review->hasAutoAuth()) {
            $request->session()->put(ReviewAccess::AUTO_AUTH_OPT_OUT_KEY, true);
        }
        $request->session()->regenerate(true);
        $access->flushRequestCache($request);
        Cookie::unqueue(ReviewAccess::COOKIE);

        return response()->json(['message' => $review->trans('messages.locked')])
            ->withCookie($access->forgetCookie())
            ->header('Cache-Control', 'no-store');
    }

    public function session(Request $request): JsonResponse
    {
        $reviewer = $request->attributes->get('reviewer');

        return response()->json([
            'name' => $reviewer->name,
            'token' => csrf_token(),
        ])->header('Cache-Control', 'no-store');
    }

    public function updateProfile(Request $request, SiteReview $review): JsonResponse
    {
        $request->merge(['name' => is_string($request->input('name')) ? trim($request->input('name')) : $request->input('name')]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ], [
            'name.required' => $review->trans('validation.name_required'),
            'name.max' => $review->trans('validation.name_max'),
        ]);

        $reviewer = $request->attributes->get('reviewer');
        DB::table('review_sessions')->where('id', $reviewer->id)->update(['name' => $data['name']]);

        return response()->json(['name' => $data['name']])->header('Cache-Control', 'no-store');
    }

    public function heartbeat(Request $request, ReviewPages $pages): JsonResponse
    {
        $data = $request->validate(['page' => $pages->rules()]);
        DB::table('review_sessions')->where('id', $request->attributes->get('reviewer')->id)
            ->update([
                'last_seen_at' => now(),
                'page' => $data['page'],
                'expires_at' => now()->addMinutes((int) config('site-review.access_minutes', 43200)),
            ]);

        return response()->json(['seen_at' => now()->toIso8601String()]);
    }

    public function people(Request $request, ReviewAccess $access): JsonResponse
    {
        $currentId = $request->attributes->get('reviewer')->id;
        $validFingerprints = $access->validFingerprints();
        $sessions = DB::table('review_sessions')
            ->where('last_seen_at', '>=', now()->subDays(30))
            ->orderByDesc('last_seen_at')
            ->get();

        $isOnline = fn ($session): bool => ! $session->ended_at
            && Carbon::parse($session->expires_at)->isFuture()
            && in_array($session->credential_fingerprint, $validFingerprints, true)
            && Carbon::parse($session->last_seen_at)->greaterThan(now()->subSeconds(90));

        $people = $sessions
            ->groupBy(fn ($session) => mb_strtolower(trim($session->name)))
            ->map(function ($group) use ($currentId, $isOnline) {
                $currentSession = $group->first(fn ($session) => $session->id === $currentId);
                $onlineSession = $group->first(fn ($session) => $session->id === $currentId && $isOnline($session))
                    ?? $group->first($isOnline);
                $latest = $group->first();
                $primary = $onlineSession ?? $currentSession ?? $latest;

                return [
                    'name' => trim(($currentSession ?? $latest)->name),
                    'page' => $primary->page,
                    'current' => $currentSession !== null,
                    'last_seen_at' => Carbon::parse($latest->last_seen_at)->toIso8601String(),
                    'online' => $onlineSession !== null,
                ];
            })
            ->values()
            ->take(30);

        return response()->json($people);
    }

    private function safeRedirect(mixed $candidate, ReviewPages $pages): string
    {
        if (is_string($candidate) && $pages->allows($candidate)) {
            return $candidate;
        }

        return '/';
    }
}
