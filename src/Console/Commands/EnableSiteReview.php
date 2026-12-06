<?php

namespace RamonDrent\SiteReview\Console\Commands;

use Illuminate\Console\Command;
use RamonDrent\SiteReview\Console\Concerns\EditsEnvFile;
use RamonDrent\SiteReview\Services\ReviewAccess;

class EnableSiteReview extends Command
{
    use EditsEnvFile;

    protected $signature = 'review:enable';

    protected $description = 'Enable site review mode in .env';

    public function handle(ReviewAccess $access): int
    {
        if (! $this->setEnvValue('SITE_REVIEW_ENABLED', 'true', legacyKey: 'FEEDBACK_ENABLED')) {
            return self::FAILURE;
        }

        $this->callSilent('config:clear');
        $this->info('Site review mode enabled.');

        if (! $access->hasPassword() && ! $this->envHasKey('SITE_REVIEW_PASSWORD_HASH') && ! config('site-review.auth_guard')) {
            $this->warn('No review password is set yet. Run `php artisan review:password --generate` to set one.');
        }

        return self::SUCCESS;
    }
}
