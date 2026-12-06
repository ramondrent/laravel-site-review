<?php

namespace RamonDrent\SiteReview\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RamonDrent\SiteReview\Services\ReviewAccess;
use RamonDrent\SiteReview\Services\ReviewPages;
use RamonDrent\SiteReview\Services\SiteReview;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InjectReviewToolbar
{
    public function handle(Request $request, Closure $next): SymfonyResponse
    {
        $response = $next($request);

        if (! $this->shouldInject($request, $response)) {
            return $response;
        }

        $content = $response->getContent();
        if (! is_string($content) || $content === '') {
            return $response;
        }

        // Skip if <x-review::toolbar /> was already rendered manually in the layout.
        if (str_contains($content, 'data-site-review-toolbar')) {
            return $response;
        }

        $pos = strripos($content, '</body>');
        if ($pos === false) {
            return $response;
        }

        $rendered = trim(view('site-review::components.toolbar')->render());
        if ($rendered === '') {
            return $response;
        }

        $injected = substr($content, 0, $pos).PHP_EOL.$rendered.PHP_EOL.substr($content, $pos);
        $response->setContent($injected);
        $response->headers->remove('Content-Length');

        return $response;
    }

    private function shouldInject(Request $request, SymfonyResponse $response): bool
    {
        $review = app(SiteReview::class);
        if (! $review->enabled() || ! $review->autoInject()) {
            return false;
        }

        if ($review->isPreviewRequest($request)) {
            return false;
        }

        if ($request->expectsJson() || $request->ajax() || ! $request->isMethod('GET')) {
            return false;
        }

        if ($request->routeIs('site-review.*')) {
            return false;
        }

        if ($response instanceof BinaryFileResponse || $response instanceof StreamedResponse) {
            return false;
        }

        if (! $response instanceof Response && ! method_exists($response, 'getContent')) {
            return false;
        }

        if ($response->isRedirection() || $response->getStatusCode() >= 400) {
            return false;
        }

        $contentType = (string) $response->headers->get('Content-Type', '');
        if ($contentType !== '' && ! str_contains(strtolower($contentType), 'text/html')) {
            return false;
        }

        $access = app(ReviewAccess::class);
        if (! $access->configured()) {
            return false;
        }

        if (! app(ReviewPages::class)->allows($request->getPathInfo())) {
            return false;
        }

        // If guest launcher is hidden and the visitor isn't signed in, inject nothing (0 KB).
        if (! $access->current($request) && ! $review->showsGuestLauncher()) {
            return false;
        }

        return true;
    }
}
