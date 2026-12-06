<?php

namespace RamonDrent\SiteReview\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SiteTextReverted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly string $key,
        public readonly string $page,
        public readonly string $before,
        public readonly string $after,
        public readonly int $version,
        public readonly string $reviewerName,
    ) {}
}
