@props([
    'key',
    'tag' => 'span',
    'default' => null,
    'shared' => false,
])
@php
  $siteCopy = app(\RamonDrent\SiteReview\Services\SiteCopy::class);
  $review = app(\RamonDrent\SiteReview\Services\SiteReview::class);
  $access = app(\RamonDrent\SiteReview\Services\ReviewAccess::class);
  $fallback = $default !== null ? (string) $default : trim((string) $slot);
  $value = $siteCopy->text($key, $fallback);
  $version = $siteCopy->version($key);
  $isShared = (bool) $shared || $siteCopy->isSharedKey($key);
  $signedIn = $review->enabled() && ! $review->isPreviewRequest(request()) && $access->current(request()) !== null;
  $token = ($signedIn && ! $siteCopy->hasDefinition($key))
      ? $siteCopy->makeToken($key, $fallback, $isShared ? '*' : request()->getPathInfo())
      : null;
  $originalText = $fallback !== '' ? $fallback : (string) ($siteCopy->definition($key)['text'] ?? '');
  $copyAttrs = array_filter([
      'data-copy-key' => $key,
      'data-copy-version' => (string) $version,
      'data-copy-shared' => $isShared ? 'true' : null,
      'data-copy-token' => $token,
      'data-copy-original' => ($signedIn && $originalText !== '') ? $originalText : null,
  ], fn ($v) => $v !== null);
@endphp
<{{ $tag }} {{ $attributes->merge($copyAttrs) }}>{{ $value }}</{{ $tag }}>
