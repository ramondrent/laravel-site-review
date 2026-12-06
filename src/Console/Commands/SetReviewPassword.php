<?php

namespace RamonDrent\SiteReview\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RamonDrent\SiteReview\Console\Concerns\EditsEnvFile;

class SetReviewPassword extends Command
{
    use EditsEnvFile;

    protected $signature = 'review:password
        {--generate : Generate and display a random shared password}
        {--enable : Also set SITE_REVIEW_ENABLED=true in .env}';

    protected $description = 'Set the shared site review password; store only its hash in .env and revoke existing access';

    public function handle(): int
    {
        $password = $this->option('generate')
            ? rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=')
            : $this->secret('New shared review password (at least 12 characters)');

        if (! is_string($password) || strlen($password) < 12 || strlen($password) > 72) {
            $this->error('Use a password between 12 and 72 bytes.');

            return self::FAILURE;
        }

        $hash = Hash::make($password);
        if (! $this->setEnvValue('SITE_REVIEW_PASSWORD_HASH', $hash, legacyKey: 'FEEDBACK_PASSWORD_HASH', quote: true)) {
            return self::FAILURE;
        }

        if ($this->option('enable')) {
            $this->setEnvValue('SITE_REVIEW_ENABLED', 'true', legacyKey: 'FEEDBACK_ENABLED');
        }

        $this->callSilent('config:clear');
        if (Schema::hasTable('review_sessions')) {
            DB::table('review_sessions')->whereNull('ended_at')->update(['ended_at' => now()]);
        }

        $this->info('Review password saved. Existing reviewer access and invite links are revoked.');
        if ($this->option('generate')) {
            $this->line('Shared password: '.$password);
        }

        if (! $this->option('enable') && ! config('site-review.enabled')) {
            $this->warn('Review mode is currently disabled. Run `php artisan review:enable` when ready.');
        }

        $this->line('Tip: Run `php artisan review:link` to generate a one-click invite link.');

        return self::SUCCESS;
    }
}
