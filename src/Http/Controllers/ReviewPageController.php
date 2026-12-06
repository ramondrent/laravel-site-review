<?php

namespace RamonDrent\SiteReview\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RamonDrent\SiteReview\Models\FeedbackNote;
use RamonDrent\SiteReview\Services\ReviewAccess;
use RamonDrent\SiteReview\Services\ReviewPages;
use RamonDrent\SiteReview\Services\SiteReview;

class ReviewPageController extends Controller
{
    public function index(Request $request, ReviewPages $pages, ReviewAccess $access, SiteReview $review): JsonResponse
    {
        abort_unless($review->enabled(), 404);

        $current = $request->query('current');
        $currentPage = is_string($current) && $pages->allows($current) ? $current : null;
        $discovered = $pages->discover($currentPage);

        // Fetch open & resolved root comments with replies count
        $notes = FeedbackNote::whereNull('parent_id')
            ->withCount('replies')
            ->latest('id')
            ->get(['id', 'page', 'name', 'body', 'section_label', 'pin_x', 'pin_y', 'resolved_at', 'created_at', 'updated_at']);

        $notesByPage = $notes->groupBy('page');

        // Fetch text edit counts & latest change timestamps per page
        $textEditsByPage = [];
        $lastActivityByPage = [];
        $textChanges = DB::table('review_changes')
            ->whereIn('kind', ['text_updated', 'text_reverted'])
            ->get(['page', 'target', 'created_at']);

        foreach ($textChanges as $change) {
            $textEditsByPage[$change->page][$change->target] = true;
            if (! isset($lastActivityByPage[$change->page]) || $change->created_at > $lastActivityByPage[$change->page]) {
                $lastActivityByPage[$change->page] = $change->created_at;
            }
        }

        // Fetch currently online reviewers per page
        $validFingerprints = $access->validFingerprints();
        $onlineByPage = [];
        $onlineSessions = DB::table('review_sessions')
            ->whereNull('ended_at')
            ->where('expires_at', '>', now())
            ->whereIn('credential_fingerprint', $validFingerprints)
            ->where('last_seen_at', '>', now()->subSeconds(90))
            ->get(['name', 'page']);

        foreach ($onlineSessions as $session) {
            $key = mb_strtolower(trim($session->name));
            $onlineByPage[$session->page][$key] = trim($session->name);
        }

        $result = [];
        foreach ($discovered as $path) {
            $pageNotes = $notesByPage->get($path, collect());
            $openNotes = $pageNotes->filter(fn ($n) => $n->resolved_at === null);
            $resolvedNotes = $pageNotes->filter(fn ($n) => $n->resolved_at !== null);

            $latestNoteAt = $pageNotes->max('updated_at');
            $latestTextAt = $lastActivityByPage[$path] ?? null;
            $lastActivity = null;
            if ($latestNoteAt && $latestTextAt) {
                $lastActivity = Carbon::parse($latestNoteAt)->greaterThan(Carbon::parse($latestTextAt))
                    ? Carbon::parse($latestNoteAt)->toIso8601String()
                    : Carbon::parse($latestTextAt)->toIso8601String();
            } elseif ($latestNoteAt) {
                $lastActivity = Carbon::parse($latestNoteAt)->toIso8601String();
            } elseif ($latestTextAt) {
                $lastActivity = Carbon::parse($latestTextAt)->toIso8601String();
            }

            $result[] = [
                'path' => $path,
                'label' => $pages->labelFor($path),
                'current' => $currentPage === $path,
                'open_comments' => $openNotes->count(),
                'resolved_comments' => $resolvedNotes->count(),
                'text_edits' => isset($textEditsByPage[$path]) ? count($textEditsByPage[$path]) : 0,
                'active_reviewers' => array_values($onlineByPage[$path] ?? []),
                'last_activity_at' => $lastActivity,
                'comments' => $openNotes->take(8)->map(fn ($n) => [
                    'id' => $n->id,
                    'name' => $n->name,
                    'body' => mb_strimwidth($n->body, 0, 120, '…'),
                    'section_label' => $n->section_label,
                    'replies_count' => (int) ($n->replies_count ?? 0),
                    'created_at' => $n->created_at?->toIso8601String(),
                ])->values()->all(),
            ];
        }

        return response()->json([
            'pages' => $result,
            'totals' => [
                'pages' => count($result),
                'open_comments' => array_sum(array_column($result, 'open_comments')),
                'resolved_comments' => array_sum(array_column($result, 'resolved_comments')),
                'text_edits' => array_sum(array_column($result, 'text_edits')),
            ],
        ])->header('Cache-Control', 'no-store');
    }
}
