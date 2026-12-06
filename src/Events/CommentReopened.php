<?php

namespace RamonDrent\SiteReview\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RamonDrent\SiteReview\Models\FeedbackNote;

class CommentReopened
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly FeedbackNote $comment,
        public readonly string $reviewerName,
    ) {}
}
