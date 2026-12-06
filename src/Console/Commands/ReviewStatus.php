<?php

namespace RamonDrent\SiteReview\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RamonDrent\SiteReview\Services\ReviewAccess;
use RamonDrent\SiteReview\Services\ReviewCursors;
use RamonDrent\SiteReview\Services\ReviewPages;
use RamonDrent\SiteReview\Services\SiteCopy;
use RamonDrent\SiteReview\Services\SiteReview;

class ReviewStatus extends Command
{
    protected $signature = 'review:status';

    protected $description = 'Show site review configuration and a per-page overview of comments and live copy edits';

    public function handle(SiteReview $review, ReviewAccess $access, ReviewPages $pages, ReviewCursors $cursors, SiteCopy $copy): int
    {
        $prefix = trim((string) config('site-review.route_prefix', 'review'), '/');

        $this->info('Laravel Site Review — Status');
        $this->table(['Setting', 'Value'], [
            ['Enabled', $review->enabled() ? 'Yes (SITE_REVIEW_ENABLED=true)' : 'No (SITE_REVIEW_ENABLED=false)'],
            ['Auto-inject toolbar', $review->autoInject() ? 'Yes' : 'No (manual <x-review::toolbar />)'],
            ['Guest launcher', $review->launcherMode().($review->showsGuestLauncher() ? ' (visible to visitors)' : ' (hidden from public visitors)')],
            ['Login page', url('/'.$prefix)],
            ['Password configured', $access->hasPassword() ? 'Yes' : 'No'],
            ['Auto-auth', $review->hasAutoAuth() ? ($review->authGuard() ? 'Guard: '.$review->authGuard() : 'Custom callback') : 'Off'],
            ['Live cursors (Reverb)', $cursors->configured() ? 'Active' : (config('site-review.cursors.enabled') ? 'Enabled (Reverb not configured)' : 'Off')],
            ['Copy file', config('site-review.copy_file') ?: '(inline <x-review::text>)'],
        ]);

        if (! Schema::hasTable('feedback_notes') || ! Schema::hasTable('site_texts')) {
            $this->warn('Review tables are not migrated yet. Run `php artisan migrate` or `php artisan review:install`.');

            return self::SUCCESS;
        }

        $openComments = DB::table('feedback_notes')->whereNull('deleted_at')->whereNull('parent_id')->whereNull('resolved_at')->count();
        $resolvedComments = DB::table('feedback_notes')->whereNull('deleted_at')->whereNull('parent_id')->whereNotNull('resolved_at')->count();
        $replies = DB::table('feedback_notes')->whereNull('deleted_at')->whereNotNull('parent_id')->count();

        $editedTextsCount = 0;
        $texts = DB::table('site_texts')->get();
        $firstChanges = DB::table('review_changes')
            ->where('kind', 'text_updated')
            ->orderBy('id')
            ->get()
            ->unique('target')
            ->keyBy('target');

        foreach ($texts as $row) {
            $original = $copy->definition($row->key)['text'] ?? ($firstChanges->get($row->key)?->before ?? null);
            if ($row->version > 0 && ($original === null || $row->body !== $original)) {
                $editedTextsCount++;
            }
        }

        $activeReviewers = Schema::hasTable('review_sessions')
            ? DB::table('review_sessions')
                ->whereNull('ended_at')
                ->where('last_seen_at', '>=', now()->subDay())
                ->distinct('name')
                ->count('name')
            : 0;

        $this->newLine();
        $this->info('Activity Summary');
        $this->table(['Metric', 'Count'], [
            ['Open comment threads', $openComments],
            ['Resolved comment threads', $resolvedComments],
            ['Thread replies', $replies],
            ['Live copy keys differing from original', $editedTextsCount],
            ['Active reviewers (last 24h)', $activeReviewers],
        ]);

        // Per-page breakdown
        $pageStats = [];
        $ensure = function (string $page) use (&$pageStats, $pages): void {
            if (! isset($pageStats[$page])) {
                $pageStats[$page] = [
                    'page' => $page,
                    'label' => $page === '*' ? 'Shared across pages' : $pages->labelFor($page),
                    'open' => 0,
                    'resolved' => 0,
                    'text_edits' => 0,
                    'last_at' => null,
                ];
            }
        };

        $commentRows = DB::table('feedback_notes')
            ->whereNull('deleted_at')
            ->whereNull('parent_id')
            ->get(['page', 'resolved_at', 'updated_at']);

        foreach ($commentRows as $row) {
            $ensure($row->page);
            if ($row->resolved_at === null) {
                $pageStats[$row->page]['open']++;
            } else {
                $pageStats[$row->page]['resolved']++;
            }
            if ($pageStats[$row->page]['last_at'] === null || $row->updated_at > $pageStats[$row->page]['last_at']) {
                $pageStats[$row->page]['last_at'] = $row->updated_at;
            }
        }

        $textChangeRows = DB::table('review_changes')
            ->whereIn('kind', ['text_updated', 'text_reverted'])
            ->get(['page', 'target', 'created_at']);

        $textKeysByPage = [];
        foreach ($textChangeRows as $row) {
            $ensure($row->page);
            $textKeysByPage[$row->page][$row->target] = true;
            if ($pageStats[$row->page]['last_at'] === null || $row->created_at > $pageStats[$row->page]['last_at']) {
                $pageStats[$row->page]['last_at'] = $row->created_at;
            }
        }
        foreach ($textKeysByPage as $page => $keys) {
            $pageStats[$page]['text_edits'] = count($keys);
        }

        if ($pageStats !== []) {
            uasort($pageStats, fn ($a, $b) => strcmp((string) ($b['last_at'] ?? ''), (string) ($a['last_at'] ?? '')));

            $this->newLine();
            $this->info('Per-Page Activity');
            $this->table(
                ['Page', 'Label', 'Open', 'Resolved', 'Edited Copy Keys', 'Last Activity'],
                array_map(fn ($row) => [
                    $row['page'],
                    $row['label'],
                    $row['open'],
                    $row['resolved'],
                    $row['text_edits'],
                    $row['last_at'] ? Carbon::parse($row['last_at'])->diffForHumans() : '—',
                ], array_values($pageStats)),
            );
        } else {
            $this->newLine();
            $this->line('No comments or copy edits recorded yet.');
        }

        if ($editedTextsCount > 0) {
            $this->line('Run `php artisan review:texts` to inspect the exact copy diffs to bring back to your codebase.');
        }

        return self::SUCCESS;
    }
}
