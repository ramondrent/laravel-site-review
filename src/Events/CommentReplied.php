<?php

namespace RamonDrent\SiteReview\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RamonDrent\SiteReview\Models\FeedbackNote;

class CommentReplied
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly FeedbackNote $reply,
        public readonly FeedbackNote $parent,
        public readonly string $reviewerName,
    ) {}
}
