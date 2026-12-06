<?php

namespace RamonDrent\SiteReview\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\URL;
use RamonDrent\SiteReview\Services\ReviewAccess;
use RamonDrent\SiteReview\Services\ReviewPages;

class CreateInviteLink extends Command
{
    protected $signature = 'review:link
        {--name= : Pre-fill the reviewer name on the invite screen}
        {--page=/ : Page path to open right after unlocking}
        {--days=14 : Expiration in days (0 = never expires until password changes)}';

    protected $description = 'Generate a one-click signed invite link so reviewers do not need the shared password';

    public function handle(ReviewAccess $access, ReviewPages $pages): int
    {
        if (! $access->hasPassword()) {
            $this->error('No review password is set yet. Run `php artisan review:install` or `php artisan review:password --generate` first.');

            return self::FAILURE;
        }

        $page = (string) $this->option('page');
        if (! $pages->allows($page)) {
            $this->error("Page path '{$page}' is not allowed by site-review.pages.");

            return self::FAILURE;
        }

        $params = [
            'fp' => $access->inviteToken(),
            'page' => $page,
        ];

        $name = $this->option('name');
        if (is_string($name) && trim($name) !== '') {
            $params['name'] = trim($name);
        }

        $days = (int) $this->option('days');
        $url = $days > 0
            ? URL::temporarySignedRoute('site-review.invite', now()->addDays($days), $params)
            : URL::signedRoute('site-review.invite', $params);

        $this->info('Share this invite link with your reviewer:');
        $this->newLine();
        $this->line($url);
        $this->newLine();
        $this->line($days > 0
            ? "Expires in {$days} day(s) or immediately when you run `php artisan review:password`."
            : 'Valid until you rotate the password with `php artisan review:password`.');

        if (! config('site-review.enabled')) {
            $this->warn('Note: SITE_REVIEW_ENABLED is currently false. Run `php artisan review:enable` before sharing.');
        }

        return self::SUCCESS;
    }
}
