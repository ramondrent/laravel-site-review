<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Enable Site Review Mode
    |--------------------------------------------------------------------------
    |
    | When enabled (and a password hash or auto-auth guard is configured),
    | reviewers can sign in to comment and edit tagged copy live.
    | Saved text edits remain visible on the site even when disabled.
    |
    */
    'enabled' => (bool) env('SITE_REVIEW_ENABLED', env('FEEDBACK_ENABLED', false)),

    /*
    |--------------------------------------------------------------------------
    | Auto-Inject Toolbar
    |--------------------------------------------------------------------------
    |
    | Automatically append the review toolbar before </body> on allowed HTML
    | pages so you don't need to edit your Blade layouts. If you still place
    | <x-review::toolbar /> manually, auto-injection skips the duplicate.
    |
    */
    'auto_inject' => (bool) env('SITE_REVIEW_AUTO_INJECT', true),

    /*
    |--------------------------------------------------------------------------
    | Guest Launcher Visibility
    |--------------------------------------------------------------------------
    |
    | Controls whether visitors who are not signed in see the floating
    | "Review website" button on public pages:
    |   'hidden' — Invisible to normal visitors (recommended for production).
    |              Reviewers sign in at /review or via a magic invite link.
    |   'always' — Show the floating unlock launcher to all visitors.
    |
    */
    'launcher' => env('SITE_REVIEW_LAUNCHER', 'hidden'),

    /*
    |--------------------------------------------------------------------------
    | Automatic Authentication for Logged-In Users (Optional)
    |--------------------------------------------------------------------------
    |
    | Set to a Laravel auth guard name (e.g. 'web') to automatically sign in
    | already-authenticated users as reviewers using their user name/email.
    | For custom authorization (e.g. admins only), call
    | SiteReview::authenticateUsing(fn ($request) => ...) in a service provider.
    |
    */
    'auth_guard' => env('SITE_REVIEW_AUTH_GUARD'),

    /*
    |--------------------------------------------------------------------------
    | Shared Password Hash
    |--------------------------------------------------------------------------
    |
    | Generate and store a bcrypt hash using `php artisan review:password`.
    | Never store the plaintext password in configuration or version control.
    |
    */
    'password_hash' => (string) env('SITE_REVIEW_PASSWORD_HASH', env('FEEDBACK_PASSWORD_HASH', '')),

    /*
    |--------------------------------------------------------------------------
    | Access Grant Lifetime (Minutes)
    |--------------------------------------------------------------------------
    |
    | How long a reviewer stays signed in on their device (sliding expiration).
    | Defaults to 43200 minutes (30 days).
    |
    */
    'access_minutes' => (int) env('SITE_REVIEW_ACCESS_MINUTES', env('FEEDBACK_ACCESS_MINUTES', 43200)),

    /*
    |--------------------------------------------------------------------------
    | Review Interface Locale
    |--------------------------------------------------------------------------
    |
    | Set to 'en' or 'nl' to force a specific language for the review toolbar
    | independently of your website's content locale, or leave null to follow
    | `app()->getLocale()`.
    |
    */
    'locale' => env('SITE_REVIEW_LOCALE'),

    /*
    |--------------------------------------------------------------------------
    | Route Prefix & Middleware
    |--------------------------------------------------------------------------
    |
    | All review endpoints and pre-built assets are served under this prefix.
    |
    */
    'route_prefix' => env('SITE_REVIEW_ROUTE_PREFIX', 'review'),
    'middleware' => ['web'],
    'prevent_caching' => true,

    /*
    |--------------------------------------------------------------------------
    | Allowed Pages
    |--------------------------------------------------------------------------
    |
    | Use ['*'] to allow comments and edits on any relative URL path, or list
    | specific paths / path => label pairs:
    |   ['/' => 'Home', '/about' => 'About us']
    |
    */
    'pages' => ['*'],

    /*
    |--------------------------------------------------------------------------
    | Editable Copy Definitions (Optional)
    |--------------------------------------------------------------------------
    |
    | You can define editable text inline via `<x-review::text key="...">`,
    | or optionally load a JSON key map (`{"key": {"page": "/", "text": "..."}}`)
    | for centralized copy management.
    |
    */
    'copy_file' => null,
    'shared_key_prefixes' => [],

    /*
    |--------------------------------------------------------------------------
    | Additional Comment Anchor Selectors & Data Attributes (Optional)
    |--------------------------------------------------------------------------
    |
    | Extra CSS selectors specific to your project's components that comment
    | pins should snap to when clicked, and allowed data-* attributes for
    | stable anchor selectors.
    |
    */
    'capture_targets' => [],
    'capture_attributes' => ['copy-key', 'review-target', 'testid'],

    /*
    |--------------------------------------------------------------------------
    | Live Multiplayer Cursors (Optional — Requires Laravel Reverb)
    |--------------------------------------------------------------------------
    |
    | Set dedicated_reverb to true only if this Reverb server is used solely
    | for review cursors and should reject all other Reverb channels.
    |
    */
    'cursors' => [
        'enabled' => (bool) env('SITE_REVIEW_CURSORS_ENABLED', env('REVIEW_CURSORS_ENABLED', false)),
        'dedicated_reverb' => (bool) env('SITE_REVIEW_DEDICATED_REVERB', false),
    ],
];
