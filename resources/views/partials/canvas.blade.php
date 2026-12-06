<section class="review-canvas" id="review-canvas" data-review-canvas role="dialog" aria-modal="true" aria-labelledby="review-canvas-title" hidden>
  <header class="review-canvas-hud">
    <div class="review-canvas-hud-left">
      <div class="review-canvas-heading">
        <span class="review-brand-mark" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="3" width="7.5" height="7.5" rx="1.8"/><rect x="13.5" y="3" width="7.5" height="7.5" rx="1.8"/><rect x="3" y="13.5" width="7.5" height="7.5" rx="1.8"/><rect x="13.5" y="13.5" width="7.5" height="7.5" rx="1.8"/></svg></span>
        <div>
          <h2 id="review-canvas-title">{{ $review->trans('ui.canvas_title') }}</h2>
          <p data-canvas-summary>{{ $review->trans('ui.canvas_subtitle') }}</p>
        </div>
      </div>
    </div>

    <div class="review-canvas-hud-center">
      <div class="review-canvas-filters" role="tablist">
        <button type="button" role="tab" aria-selected="true" data-canvas-filter="all">{{ $review->trans('ui.canvas_filter_all') }}</button>
        <button type="button" role="tab" aria-selected="false" data-canvas-filter="comments">{{ $review->trans('ui.canvas_filter_comments') }}</button>
        <button type="button" role="tab" aria-selected="false" data-canvas-filter="edited">{{ $review->trans('ui.canvas_filter_edited') }}</button>
      </div>
      <div class="review-canvas-search">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
        <input type="search" data-canvas-search placeholder="{{ $review->trans('ui.canvas_search_placeholder') }}" aria-label="{{ $review->trans('ui.canvas_search_placeholder') }}" />
      </div>
    </div>

    <div class="review-canvas-hud-right">
      <div class="review-canvas-device-toggle" role="group" aria-label="Viewport">
        <button type="button" data-canvas-device="desktop" aria-pressed="true" title="{{ $review->trans('ui.canvas_desktop') }}" aria-label="{{ $review->trans('ui.canvas_desktop') }}"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/></svg></button>
        <button type="button" data-canvas-device="mobile" aria-pressed="false" title="{{ $review->trans('ui.canvas_mobile') }}" aria-label="{{ $review->trans('ui.canvas_mobile') }}"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="7" y="2.5" width="10" height="19" rx="2.5"/><path d="M11 18.5h2"/></svg></button>
      </div>
      <button type="button" class="review-canvas-close" data-canvas-close aria-label="{{ $review->trans('ui.canvas_close') }}">
        <span>×</span>
        <kbd>Esc</kbd>
      </button>
    </div>
  </header>

  <div class="review-canvas-viewport" data-canvas-viewport>
    <p class="review-canvas-status" data-canvas-status role="status" aria-live="polite" hidden></p>
    <div class="review-canvas-world" data-canvas-world>
      <div class="review-canvas-grid" data-canvas-grid></div>
    </div>
  </div>

  <footer class="review-canvas-controls">
    <span class="review-canvas-hint" data-canvas-hint>{{ $review->trans('js.canvas_hint') }}</span>
    <div class="review-canvas-zoom-pill">
      <button type="button" data-canvas-zoom-out aria-label="{{ $review->trans('ui.canvas_zoom_out') }}" title="{{ $review->trans('ui.canvas_zoom_out') }}">−</button>
      <button type="button" class="review-canvas-zoom-readout" data-canvas-fit title="{{ $review->trans('ui.canvas_fit') }}"><span data-canvas-zoom-label>100%</span></button>
      <button type="button" data-canvas-zoom-in aria-label="{{ $review->trans('ui.canvas_zoom_in') }}" title="{{ $review->trans('ui.canvas_zoom_in') }}">+</button>
    </div>
  </footer>
</section>
