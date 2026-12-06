<?php

namespace RamonDrent\SiteReview\Console\Commands;

use Illuminate\Console\Command;
use RamonDrent\SiteReview\Console\Concerns\EditsEnvFile;

class DisableSiteReview extends Command
{
    use EditsEnvFile;

    protected $signature = 'review:disable';

    protected $description = 'Disable site review mode in .env (saved copy edits remain live)';

    public function handle(): int
    {
        if (! $this->setEnvValue('SITE_REVIEW_ENABLED', 'false', legacyKey: 'FEEDBACK_ENABLED')) {
            return self::FAILURE;
        }

        $this->callSilent('config:clear');
        $this->info('Site review mode disabled. Saved copy edits remain visible on your site.');

        return self::SUCCESS;
    }
}
