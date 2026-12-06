<?php

namespace RamonDrent\SiteReview\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use RamonDrent\SiteReview\Console\Concerns\EditsEnvFile;
use RamonDrent\SiteReview\Services\ReviewAccess;

class InstallSiteReview extends Command
{
    use EditsEnvFile;

    protected $signature = 'review:install
        {--password= : Set a specific shared password instead of generating one}
        {--launcher=hidden : Guest launcher visibility: hidden (recommended) or always}
        {--no-migrate : Skip running database migrations}
        {--force : Regenerate the password even if one is already set}';

    protected $description = 'One-command setup for Laravel Site Review (migrations, password, .env, and invite link)';

    public function handle(ReviewAccess $access): int
    {
        $this->info('Setting up Laravel Site Review...');

        if (! $this->option('no-migrate')) {
            $this->line('Running migrations...');
            $this->call('migrate');
        }

        $launcher = strtolower((string) $this->option('launcher'));
        if (! in_array($launcher, ['hidden', 'always'], true)) {
            $this->error('Invalid --launcher value. Use "hidden" or "always".');

            return self::FAILURE;
        }

        $generatedPassword = null;
        $hasExistingHash = (string) config('site-review.password_hash') !== ''
            || $this->envHasKey('SITE_REVIEW_PASSWORD_HASH');

        if (! $hasExistingHash || $this->option('force') || $this->option('password')) {
            $password = $this->option('password')
                ?: rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');

            if (! is_string($password) || strlen($password) < 12 || strlen($password) > 72) {
                $this->error('Use a password between 12 and 72 bytes.');

                return self::FAILURE;
            }

            $hash = Hash::make($password);
            if (! $this->setEnvValue('SITE_REVIEW_PASSWORD_HASH', $hash, legacyKey: 'FEEDBACK_PASSWORD_HASH', quote: true)) {
                return self::FAILURE;
            }

            Config::set('site-review.password_hash', $hash);
            if (! $this->option('password')) {
                $generatedPassword = $password;
            }

            if (Schema::hasTable('review_sessions')) {
                DB::table('review_sessions')->whereNull('ended_at')->update(['ended_at' => now()]);
            }
        }

        if (! $this->setEnvValue('SITE_REVIEW_ENABLED', 'true', legacyKey: 'FEEDBACK_ENABLED')) {
            return self::FAILURE;
        }
        if (! $this->setEnvValue('SITE_REVIEW_LAUNCHER', $launcher)) {
            return self::FAILURE;
        }

        Config::set('site-review.enabled', true);
        Config::set('site-review.launcher', $launcher);
        $this->callSilent('config:clear');

        $prefix = trim((string) config('site-review.route_prefix', 'review'), '/');
        $loginUrl = url('/'.$prefix);

        $inviteUrl = null;
        if ($access->hasPassword()) {
            try {
                $inviteUrl = URL::temporarySignedRoute(
                    'site-review.invite',
                    now()->addDays(14),
                    ['fp' => $access->inviteToken(), 'page' => '/'],
                );
            } catch (\Throwable) {
                $inviteUrl = null;
            }
        }

        $this->newLine();
        $this->info('Laravel Site Review is ready!');
        $this->line('  Toolbar:     Auto-injected on HTML pages (no layout changes needed)');
        $this->line('  Launcher:    '.$launcher.($launcher === 'hidden' ? ' (public visitors see nothing)' : ' (visible to all visitors)'));
        $this->line('  Login page:  '.$loginUrl);
        if ($generatedPassword !== null) {
            $this->line('  Password:    '.$generatedPassword);
        }
        if ($inviteUrl !== null) {
            $this->line('  Invite link: '.$inviteUrl);
            $this->line('               (Valid 14 days — share this so reviewers skip typing the password)');
        }
        $this->newLine();
        $this->line('Useful commands:');
        $this->line('  php artisan review:link      Generate a new one-click invite link');
        $this->line('  php artisan review:status    See review activity per page');
        $this->line('  php artisan review:texts     See all copy edits with before/after diffs');
        $this->line('  php artisan review:export    Export comments & copy edits as Markdown/JSON/CSV');

        return self::SUCCESS;
    }
}
