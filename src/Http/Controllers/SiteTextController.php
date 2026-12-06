<?php

namespace RamonDrent\SiteReview\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use RamonDrent\SiteReview\Events\SiteTextReverted;
use RamonDrent\SiteReview\Events\SiteTextUpdated;
use RamonDrent\SiteReview\Services\ReviewPages;
use RamonDrent\SiteReview\Services\SiteCopy;
use RamonDrent\SiteReview\Services\SiteReview;

class SiteTextController extends Controller
{
    public function update(Request $request, string $key, SiteCopy $copy, ReviewPages $pages, SiteReview $review): JsonResponse
    {
        abort_unless($review->enabled(), 404);
        $definition = $copy->definition($key) ?? $copy->verifyToken($request->input('token'), $key);
        abort_unless($definition !== null, 404);

        $data = $request->validate([
            'page' => $pages->rules(),
            'body' => ['required', 'string', 'max:5000'],
            'version' => ['required', 'integer', 'min:0'],
        ], [
            'body.required' => $review->trans('validation.text_required'),
            'body.max' => $review->trans('validation.text_max'),
        ]);

        abort_unless($definition['page'] === '*' || $definition['page'] === $data['page'], 422);
        $reviewerName = $request->attributes->get('reviewer')->name;

        $changedEvent = null;
        $previousBody = null;

        $response = DB::transaction(function () use ($key, $definition, $data, $reviewerName, $review, &$changedEvent, &$previousBody) {
            DB::table('site_texts')->insertOrIgnore([
                'key' => $key,
                'body' => $definition['text'],
                'version' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $current = DB::table('site_texts')->where('key', $key)->lockForUpdate()->first();
            if ($current->version !== (int) $data['version']) {
                return response()->json([
                    'message' => $review->trans('errors.text_conflict'),
                    'body' => $current->body,
                    'version' => $current->version,
                ], 409)->header('Cache-Control', 'no-store');
            }

            $previousBody = $current->body;

            if ($current->body !== $data['body']) {
                $newVersion = $current->version + 1;
                DB::table('site_texts')->where('key', $key)->update([
                    'body' => $data['body'],
                    'version' => $newVersion,
                    'updated_at' => now(),
                ]);
                DB::table('review_changes')->insert([
                    'page' => $definition['page'],
                    'kind' => 'text_updated',
                    'target' => $key,
                    'name' => $reviewerName,
                    'before' => $current->body,
                    'after' => $data['body'],
                    'created_at' => now(),
                ]);
                $changedEvent = new SiteTextUpdated(
                    $key,
                    $definition['page'],
                    $current->body,
                    $data['body'],
                    $newVersion,
                    $reviewerName,
                );
            }

            $fresh = (array) DB::table('site_texts')->where('key', $key)->first();
            $fresh['previous_body'] = $previousBody;

            return response()->json($fresh)->header('Cache-Control', 'no-store');
        });

        if ($changedEvent !== null) {
            event($changedEvent);
        }

        return $response;
    }

    public function revert(Request $request, string $key, SiteCopy $copy, ReviewPages $pages, SiteReview $review): JsonResponse
    {
        abort_unless($review->enabled(), 404);

        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000'],
            'restore_original' => ['nullable', 'boolean'],
            'page' => $pages->rules(nullable: true),
            'token' => ['nullable', 'string'],
        ], [
            'body.max' => $review->trans('validation.text_max'),
        ]);

        $definition = $copy->definition($key) ?? $copy->verifyToken($data['token'] ?? null, $key);
        $existing = DB::table('site_texts')->where('key', $key)->first();

        abort_unless($definition !== null || $existing !== null, 404);

        $targetBody = $data['body'] ?? null;
        if ((bool) ($data['restore_original'] ?? false) || $targetBody === null) {
            $targetBody = $definition['text'] ?? null;
            if ($targetBody === null) {
                $firstChange = DB::table('review_changes')
                    ->where('target', $key)
                    ->whereIn('kind', ['text_updated', 'text_reverted'])
                    ->orderBy('id')
                    ->first();
                $targetBody = $firstChange?->before;
            }
        }

        abort_unless(is_string($targetBody) && $targetBody !== '', 422);

        $page = $definition['page'] ?? null;
        if ($page === null) {
            $lastChange = DB::table('review_changes')
                ->where('target', $key)
                ->whereIn('kind', ['text_updated', 'text_reverted'])
                ->orderByDesc('id')
                ->first();
            $page = $lastChange?->page ?? ($data['page'] ?? '*');
        }

        $reviewerName = $request->attributes->get('reviewer')->name;
        $revertedEvent = null;

        $row = DB::transaction(function () use ($key, $page, $targetBody, $reviewerName, &$revertedEvent) {
            DB::table('site_texts')->insertOrIgnore([
                'key' => $key,
                'body' => $targetBody,
                'version' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $current = DB::table('site_texts')->where('key', $key)->lockForUpdate()->first();
            $previousBody = (string) $current->body;

            if ($previousBody !== $targetBody) {
                $newVersion = ((int) $current->version) + 1;
                DB::table('site_texts')->where('key', $key)->update([
                    'body' => $targetBody,
                    'version' => $newVersion,
                    'updated_at' => now(),
                ]);
                DB::table('review_changes')->insert([
                    'page' => $page,
                    'kind' => 'text_reverted',
                    'target' => $key,
                    'name' => $reviewerName,
                    'before' => $previousBody,
                    'after' => $targetBody,
                    'created_at' => now(),
                ]);
                $revertedEvent = new SiteTextReverted(
                    $key,
                    $page,
                    $previousBody,
                    $targetBody,
                    $newVersion,
                    $reviewerName,
                );
            }

            $fresh = (array) DB::table('site_texts')->where('key', $key)->first();
            $fresh['previous_body'] = $previousBody;

            return $fresh;
        });

        if ($revertedEvent !== null) {
            event($revertedEvent);
        }

        return response()->json($row)->header('Cache-Control', 'no-store');
    }

    public function changes(Request $request, ReviewPages $pages, SiteReview $review): JsonResponse
    {
        abort_unless($review->enabled(), 404);
        $data = $request->validate(['page' => $pages->rules(nullable: true)]);
        $changes = DB::table('review_changes')
            ->when($data['page'] ?? null, fn ($query, $page) => $query->whereIn('page', [$page, '*']))
            ->orderByDesc('id')
            ->paginate(20, ['*'], 'changes_page');

        return response()->json($changes)->header('Cache-Control', 'no-store');
    }
}
