<?php

namespace RamonDrent\SiteReview\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RamonDrent\SiteReview\Models\FeedbackNote;

class CommentMoved
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly FeedbackNote $comment,
        public readonly string $previousSectionLabel,
        public readonly string $reviewerName,
    ) {}
}
