# Laravel Site Review

Zero-config in-page commenting, live copy editing, spatial All Pages canvas overview, changelog with undo, magic invite links, reviewer presence, and optional multiplayer cursors for Laravel websites.

Built for client & team website reviews: public visitors browse your site normally (with `0 KB` overhead when the guest launcher is hidden), while reviewers sign in via a one-click invite link, `/review`, or your existing Laravel auth guard to pin comments anywhere and edit tagged copy live.

## Features

- **Zero-config auto-injection** — Automatically injects the review toolbar on HTML pages with no Blade layout changes needed (still supports manual `<x-review::toolbar />` without duplicates).
- **One-command setup** — `php artisan review:install` runs migrations, generates a bcrypt password hash, enables review mode safely (`launcher=hidden`), and prints a shareable magic invite link.
- **Magic invite links & auto-auth** — Generate one-click signed invite links (`php artisan review:link`) so clients never have to type a password, or auto-authenticate logged-in Laravel users via `SITE_REVIEW_AUTH_GUARD` / `SiteReview::authenticateUsing(...)`.
- **Stealth mode for production** — `SITE_REVIEW_LAUNCHER=hidden` (the default) keeps public visitors from ever seeing a floating "Review website" button; reviewers simply open `/review` or click an invite link.
- **All Pages spatial canvas (`O`)** — Zoom out from the current page onto an interactive Figma-style canvas showing live previews of all site pages side-by-side (Desktop or Mobile), with open comment counts, live edit badges, online reviewers, search/filters, pan & zoom, and clickable zoom-in navigation.
- **Anchored comment threads & deep links** — Click anywhere (`C`) to pin comments, reply in threads, resolve/reopen, drag pins to move them, and copy shareable `?review_comment=ID` deep links.
- **Live copy editing with Undo & Restore** — Wrap copy in `<x-review::text key="...">`. Includes optimistic concurrency (`409`), inline **Restore original**, history **Restore previous**, and `⌘Z` / `Ctrl+Z` (plus `⌘⇧Z` redo) keyboard shortcuts.
- **Production diff & export CLI** — `php artisan review:status`, `php artisan review:texts` (colored before/after diffs, JSON/Markdown export, `--sync` to `copy_file`, `--reset`), and `php artisan review:export` (`md`, `json`, `csv`).
- **Laravel events** — Dispatches `CommentCreated`, `CommentReplied`, `CommentUpdated`, `CommentMoved`, `CommentResolved`, `CommentReopened`, `CommentDeleted`, `SiteTextUpdated`, and `SiteTextReverted`.
- **Zero-build frontend** — Pre-compiled CSS and JS in `dist/` are served automatically only when needed. No Vite or npm setup required in your host project.
- **English & Dutch out of the box** — Ships with `en` and `nl` translations (`SITE_REVIEW_LOCALE`).
- **Optional multiplayer cursors** — Live named pointers powered by Laravel Reverb when `SITE_REVIEW_CURSORS_ENABLED=true` (safe alongside your app's own Reverb channels).

---

## Installation

### From a GitHub repository

Add the repository to your target Laravel project's `composer.json`:

```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "git@github.com:ramondrent/laravel-site-review.git"
        }
    ]
}
```

Then install it:

```bash
composer require ramondrent/laravel-site-review
```

*(If published to Packagist, skip adding `"repositories"` and run `composer require ramondrent/laravel-site-review` directly.)*

---

## Quickstart (1 Command)

Run the installer:

```bash
php artisan review:install
```

That's it! The installer:
1. Runs the package migrations.
2. Generates a strong shared password and writes its bcrypt hash to `.env`.
3. Enables review mode with `SITE_REVIEW_LAUNCHER=hidden` (public visitors see nothing).
4. Prints your `/review` login URL and a **14-day one-click Magic Invite Link**.

Because auto-injection is enabled by default, commenting and the **All Pages** canvas work immediately on every page without touching your Blade layouts.

*(If you prefer manual toolbar placement, set `SITE_REVIEW_AUTO_INJECT=false` and place `<x-review::toolbar />` right before `</body>` in your layout.)*

---

## Tagging Editable Copy (Optional)

Wrap any plain-text copy in `<x-review::text>` with a stable `key`:

```blade
<h1>
    <x-review::text key="home.hero.title">
        Welcome to our new website
    </x-review::text>
</h1>

{{-- Custom wrapper tag & classes --}}
<x-review::text key="home.hero.subtitle" tag="p" class="lead">
    Subtle, science-backed experiences for modern spaces.
</x-review::text>

{{-- Copy shared across multiple pages (e.g. footer or modal) --}}
<x-review::text key="footer.cta" shared>
    Book an introductory call
</x-review::text>
```

Pages without any `<x-review::text>` tags automatically hide the **Text (`T`)** tool in the toolbar so reviewers aren't confused.

---

## Artisan Commands (Production Workflow)

### Know what changed in production

```bash
# High-level overview + per-page breakdown of comments & copy edits
php artisan review:status

# Colored before/after diffs of every live copy edit that differs from original
php artisan review:texts
php artisan review:texts --since="7 days ago" --format=md
php artisan review:texts --format=json --output=copy-edits.json

# Sync production copy edits directly into your configured copy_file JSON
php artisan review:texts --sync

# Revert a single key back to its original default
php artisan review:texts --reset=home.hero.title

# Export open comments + copy diffs as Markdown, JSON, or CSV
php artisan review:export --format=md --output=review-export.md
php artisan review:export --only=comments --status=all --format=csv
```

### Invite links & access management

```bash
# Generate a one-click signed invite link (revoked automatically if password rotates)
php artisan review:link
php artisan review:link --name="Sarah" --page=/pricing --days=7

# Rotate the shared password (revokes all active sessions & invite links)
php artisan review:password --generate

# Toggle review mode on/off (saved copy edits remain live when disabled)
php artisan review:enable
php artisan review:disable
```

---

## Auto-Authenticating Logged-In Users

Skip the unlock screen completely for already logged-in team members by setting a guard in `.env`:

```dotenv
SITE_REVIEW_AUTH_GUARD=web
```

Or register a custom callback in `AppServiceProvider::boot()` (for example, admins only):

```php
use RamonDrent\SiteReview\Services\SiteReview;

SiteReview::authenticateUsing(function ($request) {
    $user = $request->user();

    return $user?->is_admin ? $user->name : null;
});
```

---

## Listening to Review Events

Listen to package events to send Slack, email, or webhook notifications:

- `RamonDrent\SiteReview\Events\CommentCreated`
- `RamonDrent\SiteReview\Events\CommentReplied`
- `RamonDrent\SiteReview\Events\CommentUpdated`
- `RamonDrent\SiteReview\Events\CommentMoved`
- `RamonDrent\SiteReview\Events\CommentResolved`
- `RamonDrent\SiteReview\Events\CommentReopened`
- `RamonDrent\SiteReview\Events\CommentDeleted`
- `RamonDrent\SiteReview\Events\SiteTextUpdated`
- `RamonDrent\SiteReview\Events\SiteTextReverted`

---

## Keyboard Shortcuts

- `V` — Browse mode
- `C` — Place comment mode (`⇧C` toggles comment pins visibility)
- `T` — Edit text mode (auto-hidden on pages without editable copy)
- `O` — Toggle **All Pages** spatial canvas overview (`+`/`-` zoom, `0` fit, drag to pan, `⌘/Ctrl + scroll` zoom)
- `⌘/Ctrl + Z` — Undo last text edit or comment resolve/reopen (`⌘/Ctrl + ⇧ + Z` to redo)
- `⌘/Ctrl + Enter` — Submit active comment or text edit
- `Esc` — Close active panel, editor, or canvas

---

## Configuration (Optional)

Publish the config file if you want to customize routes, page labels, launcher visibility, or a centralized JSON copy file:

```bash
php artisan vendor:publish --tag=site-review-config
```

Key options in `config/site-review.php`:

```php
return [
    'enabled' => (bool) env('SITE_REVIEW_ENABLED', false),
    'auto_inject' => (bool) env('SITE_REVIEW_AUTO_INJECT', true),
    'launcher' => env('SITE_REVIEW_LAUNCHER', 'hidden'), // 'hidden' or 'always'
    'auth_guard' => env('SITE_REVIEW_AUTH_GUARD'),
    'locale' => env('SITE_REVIEW_LOCALE'), // null follows app()->getLocale()
    'route_prefix' => env('SITE_REVIEW_ROUTE_PREFIX', 'review'),

    // Allow all pages with ['*'], or restrict & label specific routes:
    'pages' => [
        '/' => 'Home',
        '/about' => 'About',
        '/contact' => 'Contact',
    ],

    // Optional centralized defaults file: {"home-001": {"page": "/", "text": "..."}}
    'copy_file' => null,
];
```

### Optional Live Cursors (Laravel Reverb)

1. Install Reverb in the host project: `composer require laravel/reverb`
2. Set `SITE_REVIEW_CURSORS_ENABLED=true` and configure `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`, `REVERB_HOST`, `REVERB_PORT`, and `REVERB_SCHEME` in `.env`.
3. Run `php artisan reverb:start`.

By default, `cursors.dedicated_reverb` is `false` so your host application's existing Reverb channels continue working untouched.

---

## Rebuilding Package Assets (Package Development)

Pre-built assets in `dist/` are committed so consumers never need Node/Vite. When editing files in `resources/js/` or `resources/css/`:

```bash
npm install
npm run build
```
