<?php

namespace RamonDrent\SiteReview\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RamonDrent\SiteReview\Events\SiteTextReverted;
use RamonDrent\SiteReview\Services\SiteCopy;

class InspectSiteTexts extends Command
{
    protected $signature = 'review:texts
        {--page= : Filter edits by page path (e.g. /about or *)}
        {--since= : Only include texts updated since a date/time (e.g. "7 days ago", "2026-11-01")}
        {--all : Include rows whose current text matches the original default}
        {--format=diff : Output format: diff, table, json, md}
        {--sync : Write current edited texts into your configured site-review.copy_file JSON}
        {--output= : Write output to a file path}
        {--reset= : Revert a specific copy key back to its original default text}';

    protected $description = 'Inspect live copy edits (with before/after diffs) so you know exactly what changed in production';

    public function handle(SiteCopy $copy): int
    {
        if (! Schema::hasTable('site_texts')) {
            $this->error('The site_texts table does not exist. Run `php artisan migrate` first.');

            return self::FAILURE;
        }

        $entries = $this->collectEntries($copy);

        if ($resetKey = $this->option('reset')) {
            return $this->resetKey((string) $resetKey, $entries);
        }

        if ($this->option('sync')) {
            return $this->syncToCopyFile($copy, $entries);
        }

        if ($entries === []) {
            $this->info('No live copy edits differ from the original text. Everything is in sync!');

            return self::SUCCESS;
        }

        $format = strtolower((string) $this->option('format'));
        $output = match ($format) {
            'json' => $this->renderJson($entries),
            'md', 'markdown' => $this->renderMarkdown($entries),
            'table' => null,
            default => $this->renderDiff($entries),
        };

        if ($outFile = $this->option('output')) {
            $content = $output ?? $this->renderMarkdown($entries);
            if (file_put_contents((string) $outFile, $content) === false) {
                $this->error("Could not write to {$outFile}.");

                return self::FAILURE;
            }
            $this->info(count($entries)." edited text(s) written to {$outFile}.");

            return self::SUCCESS;
        }

        if ($format === 'table') {
            $this->table(
                ['Key', 'Page', 'Version', 'Updated By', 'Updated At', 'Current Text'],
                array_map(fn ($e) => [
                    $e['key'],
                    $e['page'],
                    'v'.$e['version'],
                    $e['updated_by'] ?? '—',
                    $e['updated_at'] ?? '—',
                    mb_strimwidth(str_replace(["\r", "\n"], ' ', $e['current']), 0, 70, '…'),
                ], $entries),
            );

            return self::SUCCESS;
        }

        if ($format === 'diff') {
            $this->printColoredDiff($entries);

            return self::SUCCESS;
        }

        $this->output->write((string) $output);

        return self::SUCCESS;
    }

    /**
     * @return list<array{key: string, page: string, original: ?string, current: string, version: int, updated_by: ?string, updated_at: ?string, changed: bool}>
     */
    private function collectEntries(SiteCopy $copy): array
    {
        $since = null;
        if ($rawSince = $this->option('since')) {
            $since = Carbon::parse((string) $rawSince);
        }

        $pageFilter = $this->option('page');
        $includeAll = (bool) $this->option('all');

        $rows = DB::table('site_texts')
            ->when($since !== null, fn ($q) => $q->where('updated_at', '>=', $since))
            ->orderByDesc('updated_at')
            ->get();

        $allChanges = Schema::hasTable('review_changes')
            ? DB::table('review_changes')
                ->whereIn('kind', ['text_updated', 'text_reverted'])
                ->orderBy('id')
                ->get()
            : collect();

        $firstChangeByKey = $allChanges->unique('target')->keyBy('target');
        $lastChangeByKey = $allChanges->reverse()->unique('target')->keyBy('target');

        $entries = [];
        foreach ($rows as $row) {
            $def = $copy->definition($row->key);
            $first = $firstChangeByKey->get($row->key);
            $last = $lastChangeByKey->get($row->key);

            $page = $def['page'] ?? ($last?->page ?? ($first?->page ?? '?'));
            if (is_string($pageFilter) && $pageFilter !== '' && $page !== $pageFilter) {
                continue;
            }

            $original = $def['text'] ?? ($first?->before ?? null);
            $changed = $original === null ? ((int) $row->version > 0) : ($row->body !== $original);

            if (! $includeAll && ! $changed) {
                continue;
            }

            $entries[] = [
                'key' => (string) $row->key,
                'page' => (string) $page,
                'original' => $original,
                'current' => (string) $row->body,
                'version' => (int) $row->version,
                'updated_by' => $last?->name,
                'updated_at' => $row->updated_at ? Carbon::parse($row->updated_at)->toIso8601String() : null,
                'changed' => $changed,
            ];
        }

        return $entries;
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     */
    private function printColoredDiff(array $entries): void
    {
        $this->info(count($entries).' edited copy key(s) found:');
        $this->newLine();

        foreach ($entries as $entry) {
            $meta = array_filter([
                $entry['page'],
                'v'.$entry['version'],
                $entry['updated_by'] ? 'by '.$entry['updated_by'] : null,
                $entry['updated_at'] ? Carbon::parse($entry['updated_at'])->diffForHumans() : null,
            ]);
            $this->line("<fg=yellow;options=bold>{$entry['key']}</> <fg=gray>(".implode(' · ', $meta).')</>');

            if ($entry['original'] !== null) {
                foreach (explode("\n", (string) $entry['original']) as $line) {
                    $this->line('<fg=red>  - '.$line.'</>');
                }
            }
            foreach (explode("\n", (string) $entry['current']) as $line) {
                $this->line('<fg=green>  + '.$line.'</>');
            }
            $this->newLine();
        }
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     */
    private function renderDiff(array $entries): string
    {
        $lines = [];
        foreach ($entries as $entry) {
            $lines[] = "{$entry['key']} ({$entry['page']} · v{$entry['version']})";
            if ($entry['original'] !== null) {
                foreach (explode("\n", (string) $entry['original']) as $l) {
                    $lines[] = "  - {$l}";
                }
            }
            foreach (explode("\n", (string) $entry['current']) as $l) {
                $lines[] = "  + {$l}";
            }
            $lines[] = '';
        }

        return implode(PHP_EOL, $lines);
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     */
    private function renderJson(array $entries): string
    {
        $mapped = [];
        foreach ($entries as $entry) {
            $mapped[$entry['key']] = $entry;
        }

        return json_encode($mapped, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).PHP_EOL;
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     */
    private function renderMarkdown(array $entries): string
    {
        $out = ['# Live Copy Edits', ''];
        $byPage = [];
        foreach ($entries as $entry) {
            $byPage[$entry['page']][] = $entry;
        }

        foreach ($byPage as $page => $pageEntries) {
            $out[] = "## `{$page}`";
            $out[] = '';
            foreach ($pageEntries as $entry) {
                $by = $entry['updated_by'] ? " — *{$entry['updated_by']}*" : '';
                $out[] = "### `{$entry['key']}` (v{$entry['version']}{$by})";
                $out[] = '';
                $out[] = '```diff';
                if ($entry['original'] !== null) {
                    foreach (explode("\n", (string) $entry['original']) as $l) {
                        $out[] = "- {$l}";
                    }
                }
                foreach (explode("\n", (string) $entry['current']) as $l) {
                    $out[] = "+ {$l}";
                }
                $out[] = '```';
                $out[] = '';
            }
        }

        return implode(PHP_EOL, $out);
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     */
    private function syncToCopyFile(SiteCopy $copy, array $entries): int
    {
        $path = config('site-review.copy_file');
        if (! is_string($path) || $path === '') {
            $this->error('No `site-review.copy_file` is configured. Set it in config/site-review.php or use `--format=json --output=copy-edits.json`.');

            return self::FAILURE;
        }

        $definitions = $copy->definitions();
        $updated = 0;

        foreach ($entries as $entry) {
            $key = $entry['key'];
            $existing = $definitions[$key] ?? ['page' => $entry['page'], 'text' => $entry['original'] ?? ''];
            if (($existing['text'] ?? null) !== $entry['current']) {
                $definitions[$key] = [
                    'page' => $existing['page'] ?? $entry['page'],
                    'text' => $entry['current'],
                ];
                $updated++;
            }
        }

        if ($updated === 0) {
            $this->info('copy_file is already up to date with site_texts.');

            return self::SUCCESS;
        }

        $json = json_encode($definitions, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).PHP_EOL;
        if (file_put_contents($path, $json, LOCK_EX) === false) {
            $this->error("Could not write to {$path}.");

            return self::FAILURE;
        }

        $this->info("Synced {$updated} updated text(s) into {$path}.");

        return self::SUCCESS;
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     */
    private function resetKey(string $key, array $entries): int
    {
        $row = DB::table('site_texts')->where('key', $key)->first();
        if (! $row) {
            $this->error("Copy key '{$key}' was not found in site_texts.");

            return self::FAILURE;
        }

        $entry = collect($entries)->firstWhere('key', $key);
        $original = $entry['original'] ?? null;

        if ($original === null) {
            $first = DB::table('review_changes')
                ->where('target', $key)
                ->whereIn('kind', ['text_updated', 'text_reverted'])
                ->orderBy('id')
                ->first();
            $original = $first?->before;
        }

        if ($original === null) {
            $this->error("Could not determine the original default text for '{$key}'.");

            return self::FAILURE;
        }

        $page = $entry['page'] ?? '*';
        $before = (string) $row->body;
        $newVersion = ((int) $row->version) + 1;

        DB::transaction(function () use ($key, $page, $before, $original, $newVersion) {
            DB::table('site_texts')->where('key', $key)->update([
                'body' => $original,
                'version' => $newVersion,
                'updated_at' => now(),
            ]);
            DB::table('review_changes')->insert([
                'page' => $page,
                'kind' => 'text_reverted',
                'target' => $key,
                'name' => 'CLI',
                'before' => $before,
                'after' => $original,
                'created_at' => now(),
            ]);
        });

        event(new SiteTextReverted($key, $page, $before, $original, $newVersion, 'CLI'));
        $this->info("Reverted '{$key}' back to its original text.");

        return self::SUCCESS;
    }
}
