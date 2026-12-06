<?php

namespace RamonDrent\SiteReview\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RamonDrent\SiteReview\Models\FeedbackNote;
use RamonDrent\SiteReview\Services\ReviewPages;
use RamonDrent\SiteReview\Services\SiteCopy;

class ExportReview extends Command
{
    protected $signature = 'review:export
        {--format=md : Output format: md, json, csv}
        {--only=all : What to export: all, comments, texts}
        {--status=open : Comment status filter: open, resolved, all}
        {--page= : Filter by page path (e.g. /about)}
        {--since= : Only include items updated since a date/time}
        {--output= : Write export to a file instead of printing to stdout}';

    protected $description = 'Export site review comments and live copy edits as Markdown, JSON, or CSV';

    public function handle(ReviewPages $pages, SiteCopy $copy): int
    {
        if (! Schema::hasTable('feedback_notes') || ! Schema::hasTable('site_texts')) {
            $this->error('Review tables do not exist yet. Run `php artisan migrate` first.');

            return self::FAILURE;
        }

        $only = strtolower((string) $this->option('only'));
        $status = strtolower((string) $this->option('status'));
        $format = strtolower((string) $this->option('format'));
        $pageFilter = $this->option('page');
        $since = $this->option('since') ? Carbon::parse((string) $this->option('since')) : null;

        $comments = in_array($only, ['all', 'comments'], true)
            ? $this->fetchComments($status, $pageFilter, $since)
            : [];

        $texts = in_array($only, ['all', 'texts'], true)
            ? $this->fetchTexts($copy, $pageFilter, $since)
            : [];

        $content = match ($format) {
            'json' => json_encode([
                'exported_at' => now()->toIso8601String(),
                'comments' => $comments,
                'texts' => $texts,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).PHP_EOL,
            'csv' => $this->renderCsv($comments, $texts),
            default => $this->renderMarkdown($comments, $texts, $pages),
        };

        if ($outFile = $this->option('output')) {
            if (file_put_contents((string) $outFile, $content) === false) {
                $this->error("Could not write export to {$outFile}.");

                return self::FAILURE;
            }
            $this->info('Exported '.count($comments).' comment thread(s) and '.count($texts)." copy edit(s) to {$outFile}.");

            return self::SUCCESS;
        }

        $this->output->write($content);

        return self::SUCCESS;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchComments(string $status, mixed $pageFilter, ?Carbon $since): array
    {
        $query = FeedbackNote::query()
            ->whereNull('parent_id')
            ->with('replies')
            ->orderBy('page')
            ->orderBy('id');

        if ($status === 'open') {
            $query->whereNull('resolved_at');
        } elseif ($status === 'resolved') {
            $query->whereNotNull('resolved_at');
        }

        if (is_string($pageFilter) && $pageFilter !== '') {
            $query->where('page', $pageFilter);
        }

        if ($since !== null) {
            $query->where('updated_at', '>=', $since);
        }

        return $query->get()->map(fn (FeedbackNote $note) => [
            'id' => $note->id,
            'page' => $note->page,
            'section_label' => $note->section_label,
            'author' => $note->name,
            'body' => $note->body,
            'resolved' => $note->resolved_at !== null,
            'resolved_by' => $note->resolved_by,
            'created_at' => $note->created_at?->toIso8601String(),
            'replies' => $note->replies->map(fn (FeedbackNote $reply) => [
                'id' => $reply->id,
                'author' => $reply->name,
                'body' => $reply->body,
                'created_at' => $reply->created_at?->toIso8601String(),
            ])->values()->all(),
        ])->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchTexts(SiteCopy $copy, mixed $pageFilter, ?Carbon $since): array
    {
        $rows = DB::table('site_texts')
            ->when($since !== null, fn ($q) => $q->where('updated_at', '>=', $since))
            ->orderBy('key')
            ->get();

        $changes = Schema::hasTable('review_changes')
            ? DB::table('review_changes')->whereIn('kind', ['text_updated', 'text_reverted'])->orderBy('id')->get()
            : collect();

        $firstByKey = $changes->unique('target')->keyBy('target');
        $lastByKey = $changes->reverse()->unique('target')->keyBy('target');

        $result = [];
        foreach ($rows as $row) {
            $def = $copy->definition($row->key);
            $first = $firstByKey->get($row->key);
            $last = $lastByKey->get($row->key);
            $page = $def['page'] ?? ($last?->page ?? ($first?->page ?? '?'));

            if (is_string($pageFilter) && $pageFilter !== '' && $page !== $pageFilter) {
                continue;
            }

            $original = $def['text'] ?? ($first?->before ?? null);
            $changed = $original === null ? ((int) $row->version > 0) : ($row->body !== $original);
            if (! $changed) {
                continue;
            }

            $result[] = [
                'key' => $row->key,
                'page' => $page,
                'original' => $original,
                'current' => $row->body,
                'version' => (int) $row->version,
                'updated_by' => $last?->name,
                'updated_at' => $row->updated_at ? Carbon::parse($row->updated_at)->toIso8601String() : null,
            ];
        }

        return $result;
    }

    /**
     * @param  list<array<string, mixed>>  $comments
     * @param  list<array<string, mixed>>  $texts
     */
    private function renderMarkdown(array $comments, array $texts, ReviewPages $pages): string
    {
        $out = [
            '# Site Review Export',
            '',
            '_Exported '.now()->toDateTimeString().'_',
            '',
        ];

        if ($comments === [] && $texts === []) {
            $out[] = 'No matching comments or live copy edits found.';

            return implode(PHP_EOL, $out).PHP_EOL;
        }

        $allPages = array_values(array_unique(array_merge(
            array_column($comments, 'page'),
            array_column($texts, 'page'),
        )));
        sort($allPages);

        foreach ($allPages as $page) {
            $label = $page === '*' ? 'Shared across pages' : $pages->labelFor($page);
            $out[] = "## {$label} (`{$page}`)";
            $out[] = '';

            $pageComments = array_values(array_filter($comments, fn ($c) => $c['page'] === $page));
            if ($pageComments !== []) {
                $out[] = '### Comments';
                $out[] = '';
                foreach ($pageComments as $c) {
                    $box = $c['resolved'] ? '[x]' : '[ ]';
                    $body = str_replace("\n", "\n  ", (string) $c['body']);
                    $out[] = "- {$box} **{$c['author']}** on *{$c['section_label']}* (#{$c['id']}): {$body}";
                    foreach ($c['replies'] as $r) {
                        $rBody = str_replace("\n", "\n    ", (string) $r['body']);
                        $out[] = "  - **{$r['author']}**: {$rBody}";
                    }
                }
                $out[] = '';
            }

            $pageTexts = array_values(array_filter($texts, fn ($t) => $t['page'] === $page));
            if ($pageTexts !== []) {
                $out[] = '### Copy Edits';
                $out[] = '';
                foreach ($pageTexts as $t) {
                    $by = $t['updated_by'] ? " by {$t['updated_by']}" : '';
                    $out[] = "#### `{$t['key']}` (v{$t['version']}{$by})";
                    $out[] = '```diff';
                    if ($t['original'] !== null) {
                        foreach (explode("\n", (string) $t['original']) as $line) {
                            $out[] = "- {$line}";
                        }
                    }
                    foreach (explode("\n", (string) $t['current']) as $line) {
                        $out[] = "+ {$line}";
                    }
                    $out[] = '```';
                    $out[] = '';
                }
            }
        }

        return implode(PHP_EOL, $out).PHP_EOL;
    }

    /**
     * @param  list<array<string, mixed>>  $comments
     * @param  list<array<string, mixed>>  $texts
     */
    private function renderCsv(array $comments, array $texts): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, ['type', 'page', 'target_or_section', 'status', 'author', 'before', 'after_or_body', 'timestamp']);

        foreach ($comments as $c) {
            fputcsv($handle, [
                'comment',
                $c['page'],
                $c['section_label'],
                $c['resolved'] ? 'resolved' : 'open',
                $c['author'],
                '',
                $c['body'],
                $c['created_at'] ?? '',
            ]);
            foreach ($c['replies'] as $r) {
                fputcsv($handle, [
                    'reply',
                    $c['page'],
                    $c['section_label'],
                    $c['resolved'] ? 'resolved' : 'open',
                    $r['author'],
                    '',
                    $r['body'],
                    $r['created_at'] ?? '',
                ]);
            }
        }

        foreach ($texts as $t) {
            fputcsv($handle, [
                'text_edit',
                $t['page'],
                $t['key'],
                'v'.$t['version'],
                $t['updated_by'] ?? '',
                $t['original'] ?? '',
                $t['current'],
                $t['updated_at'] ?? '',
            ]);
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}
