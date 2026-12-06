import { applyReviewerColor, initials, onReady, t, typing } from './review-ui';
import { prefersReducedMotion, TONEN_EASE_CSS } from './comment-morph';

const MIN_SCALE = 0.35;
const MAX_SCALE = 2.0;

export function initReviewCanvas() {
  onReady(() => {
    const root = document.querySelector('[data-feedback]');
    if (!root) return;

    const canvas = root.querySelector('[data-review-canvas]');
    const toggleBtn = root.querySelector('[data-review-canvas-toggle]');
    const boardOpenBtn = root.querySelector('[data-review-canvas-open]');
    if (!canvas || !toggleBtn) return;

    const $ = selector => canvas.querySelector(selector);
    const viewport = $('[data-canvas-viewport]');
    const world = $('[data-canvas-world]');
    const grid = $('[data-canvas-grid]');
    const statusEl = $('[data-canvas-status]');
    const summaryEl = $('[data-canvas-summary]');
    const searchInput = $('[data-canvas-search]');
    const closeBtn = $('[data-canvas-close]');
    const zoomLabel = $('[data-canvas-zoom-label]');
    const zoomInBtn = $('[data-canvas-zoom-in]');
    const zoomOutBtn = $('[data-canvas-zoom-out]');
    const fitBtn = $('[data-canvas-fit]');
    const filterButtons = [...canvas.querySelectorAll('[data-canvas-filter]')];
    const deviceButtons = [...canvas.querySelectorAll('[data-canvas-device]')];

    let isOpen = false;
    let navigating = false;
    let pagesData = [];
    let totals = { pages: 0, open_comments: 0, resolved_comments: 0, text_edits: 0 };
    let filter = 'all';
    let device = 'desktop';
    let query = '';
    let panX = 0;
    let panY = 0;
    let scale = 1;
    let dragging = null;
    let activeAnim = null;
    let iframeObserver = null;

    function clampScale(next) {
      return Math.max(MIN_SCALE, Math.min(MAX_SCALE, next));
    }

    function applyTransform() {
      world.style.transform = `translate3d(${panX.toFixed(1)}px, ${panY.toFixed(1)}px, 0) scale(${scale.toFixed(4)})`;
      zoomLabel.textContent = `${Math.round(scale * 100)}%`;
      const gridStep = Math.max(12, Math.round(28 * scale));
      viewport.style.backgroundSize = `${gridStep}px ${gridStep}px`;
      viewport.style.backgroundPosition = `${Math.round(panX)}px ${Math.round(panY)}px`;
    }

    function fitCanvas({ animate = false } = {}) {
      const vw = viewport.clientWidth || window.innerWidth;
      const vh = viewport.clientHeight || (window.innerHeight - 120);
      const gw = grid.offsetWidth || vw;
      const gh = grid.offsetHeight || vh;

      const padX = 72;
      const padY = 56;
      const fitScale = Math.min(1, (vw - padX * 2) / Math.max(1, gw), (vh - padY * 2) / Math.max(1, gh));
      scale = clampScale(Math.max(0.55, fitScale));
      panX = (vw - gw * scale) / 2;
      panY = Math.max(28, (vh - gh * scale) / 2);

      if (animate && !prefersReducedMotion()) {
        world.classList.add('is-settling');
        applyTransform();
        window.setTimeout(() => world.classList.remove('is-settling'), 260);
      } else {
        applyTransform();
      }
    }

    function zoomAround(nextScale, clientX, clientY, { animate = false } = {}) {
      const clamped = clampScale(nextScale);
      if (Math.abs(clamped - scale) < 0.001) return;
      const rect = viewport.getBoundingClientRect();
      const vx = clientX - rect.left;
      const vy = clientY - rect.top;
      const worldX = (vx - panX) / scale;
      const worldY = (vy - panY) / scale;
      scale = clamped;
      panX = vx - worldX * scale;
      panY = vy - worldY * scale;

      if (animate && !prefersReducedMotion()) {
        world.classList.add('is-settling');
        applyTransform();
        window.setTimeout(() => world.classList.remove('is-settling'), 220);
      } else {
        applyTransform();
      }
    }

    function zoomFromCenter(factor) {
      const rect = viewport.getBoundingClientRect();
      zoomAround(scale * factor, rect.left + rect.width / 2, rect.top + rect.height / 2, { animate: true });
    }

    function filteredPages() {
      const q = query.trim().toLowerCase();
      return pagesData.filter(page => {
        if (filter === 'comments' && page.open_comments === 0) return false;
        if (filter === 'edited' && page.text_edits === 0) return false;
        if (q) {
          const hay = `${page.label} ${page.path}`.toLowerCase();
          if (!hay.includes(q)) return false;
        }
        return true;
      });
    }

    function previewUrlFor(path) {
      const url = new URL(path, location.origin);
      url.searchParams.set('__review_preview', '1');
      return url.toString();
    }

    function navigateTo(url, cardEl) {
      if (navigating) return;
      const targetUrl = new URL(url, location.origin);
      const isSamePage = targetUrl.pathname === location.pathname && !targetUrl.search;

      if (isSamePage) {
        closeCanvas();
        return;
      }

      navigating = true;
      if (prefersReducedMotion() || !cardEl || typeof canvas.animate !== 'function') {
        location.href = targetUrl.toString();
        return;
      }

      const rect = cardEl.getBoundingClientRect();
      const cx = rect.left + rect.width / 2;
      const cy = rect.top + rect.height / 2;
      const ox = ((cx / window.innerWidth) * 100).toFixed(1);
      const oy = ((cy / window.innerHeight) * 100).toFixed(1);

      canvas.style.transformOrigin = `${ox}% ${oy}%`;
      const anim = canvas.animate(
        [
          { transform: 'scale(1)', opacity: 1 },
          { transform: 'scale(1.38)', opacity: 0 },
        ],
        { duration: 220, easing: TONEN_EASE_CSS, fill: 'forwards' },
      );
      anim.onfinish = () => {
        location.href = targetUrl.toString();
      };
    }

    function ensureObserver() {
      if (iframeObserver) iframeObserver.disconnect();
      if (typeof IntersectionObserver !== 'function') return;
      iframeObserver = new IntersectionObserver(entries => {
        for (const entry of entries) {
          if (!entry.isIntersecting) continue;
          const iframe = entry.target;
          if (iframe.dataset.src && !iframe.src) {
            iframe.src = iframe.dataset.src;
            iframeObserver.unobserve(iframe);
          }
        }
      }, { root: viewport, rootMargin: '250px' });
    }

    function renderGrid() {
      ensureObserver();
      grid.replaceChildren();
      grid.dataset.device = device;
      const visible = filteredPages();

      if (visible.length === 0) {
        statusEl.textContent = t('canvas_empty');
        statusEl.hidden = false;
        return;
      }

      statusEl.hidden = true;
      const maxCols = device === 'mobile'
        ? (window.innerWidth <= 600 ? 1 : (window.innerWidth <= 900 ? 2 : 4))
        : (window.innerWidth <= 600 ? 1 : (window.innerWidth <= 900 ? 2 : 3));
      const cols = Math.max(1, Math.min(visible.length, maxCols));
      const colWidth = device === 'mobile' ? 224 : (window.innerWidth <= 900 ? 340 : 384);
      grid.style.gridTemplateColumns = `repeat(${cols}, ${colWidth}px)`;
      const frag = document.createDocumentFragment();

      for (const page of visible) {
        const card = document.createElement('article');
        card.className = `review-artboard${page.current ? ' is-current' : ''}`;
        card.dataset.path = page.path;

        // Artboard top label bar (Figma frame header style)
        const header = document.createElement('div');
        header.className = 'review-artboard-header';

        const titleWrap = document.createElement('div');
        titleWrap.className = 'review-artboard-title';
        const nameEl = document.createElement('strong');
        nameEl.textContent = page.label;
        const pathEl = document.createElement('span');
        pathEl.className = 'review-artboard-path';
        pathEl.textContent = page.path;
        titleWrap.append(nameEl, pathEl);

        if (page.current) {
          const badge = document.createElement('span');
          badge.className = 'review-artboard-current-badge';
          badge.textContent = t('canvas_current_badge');
          titleWrap.append(badge);
        }

        const badges = document.createElement('div');
        badges.className = 'review-artboard-badges';

        if (Array.isArray(page.active_reviewers) && page.active_reviewers.length > 0) {
          const peopleGroup = document.createElement('div');
          peopleGroup.className = 'review-artboard-avatars';
          for (const personName of page.active_reviewers.slice(0, 3)) {
            const av = document.createElement('span');
            av.className = 'review-avatar review-artboard-avatar';
            av.textContent = initials(personName);
            av.title = personName;
            applyReviewerColor(av, personName);
            peopleGroup.append(av);
          }
          badges.append(peopleGroup);
        }

        if (page.open_comments > 0) {
          const openPill = document.createElement('span');
          openPill.className = 'review-artboard-pill is-comments';
          openPill.textContent = t(page.open_comments === 1 ? 'canvas_open_singular' : 'canvas_open_plural', { count: page.open_comments });
          badges.append(openPill);
        }

        if (page.text_edits > 0) {
          const editPill = document.createElement('span');
          editPill.className = 'review-artboard-pill is-edits';
          editPill.textContent = t(page.text_edits === 1 ? 'canvas_edit_singular' : 'canvas_edit_plural', { count: page.text_edits });
          badges.append(editPill);
        }

        header.append(titleWrap, badges);

        // Live preview stage
        const frameBtn = document.createElement('button');
        frameBtn.type = 'button';
        frameBtn.className = 'review-artboard-frame';
        frameBtn.setAttribute('aria-label', `${t('canvas_open_page')}: ${page.label} (${page.path})`);

        const shimmer = document.createElement('div');
        shimmer.className = 'review-artboard-skeleton';

        const iframe = document.createElement('iframe');
        iframe.className = 'review-artboard-iframe';
        iframe.title = page.label;
        iframe.tabIndex = -1;
        iframe.loading = 'lazy';
        iframe.setAttribute('aria-hidden', 'true');
        iframe.setAttribute('sandbox', 'allow-same-origin allow-scripts');
        iframe.dataset.src = previewUrlFor(page.path);
        iframe.addEventListener('load', () => {
          iframe.classList.add('is-loaded');
          shimmer.classList.add('is-hidden');
        });
        if (iframeObserver) {
          iframeObserver.observe(iframe);
        } else {
          iframe.src = iframe.dataset.src;
        }

        const shield = document.createElement('div');
        shield.className = 'review-artboard-shield';
        const cta = document.createElement('span');
        cta.className = 'review-artboard-open-cta';
        cta.textContent = `${t('canvas_open_page')} →`;
        shield.append(cta);

        frameBtn.append(shimmer, iframe, shield);
        frameBtn.addEventListener('click', () => navigateTo(page.path, card));

        card.append(header, frameBtn);

        // Clickable open comment previews directly on the artboard card
        if (Array.isArray(page.comments) && page.comments.length > 0) {
          const commentsWrap = document.createElement('div');
          commentsWrap.className = 'review-artboard-comments';

          for (const comment of page.comments.slice(0, 3)) {
            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'review-artboard-comment-chip';

            const av = document.createElement('span');
            av.className = 'review-avatar review-artboard-comment-avatar';
            av.textContent = initials(comment.name);
            applyReviewerColor(av, comment.name);

            const body = document.createElement('span');
            body.className = 'review-artboard-comment-text';
            body.textContent = comment.body;

            chip.append(av, body);
            if (comment.replies_count > 0) {
              const count = document.createElement('span');
              count.className = 'review-artboard-comment-replies';
              count.textContent = `+${comment.replies_count}`;
              chip.append(count);
            }

            chip.addEventListener('click', () => {
              const target = new URL(page.path, location.origin);
              target.searchParams.set('review_comment', String(comment.id));
              navigateTo(target.toString(), card);
            });
            commentsWrap.append(chip);
          }

          card.append(commentsWrap);
        }

        frag.append(card);
      }

      grid.append(frag);
      requestAnimationFrame(() => fitCanvas());
    }

    async function loadPages() {
      statusEl.textContent = t('canvas_loading');
      statusEl.hidden = false;
      grid.replaceChildren();
      try {
        const url = new URL(root.dataset.pagesUrl, location.origin);
        url.searchParams.set('current', location.pathname);
        const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
        if (response.status === 401 || response.status === 404) {
          document.dispatchEvent(new Event('review:expired'));
          closeCanvas();
          return;
        }
        if (!response.ok) throw new Error();
        const data = await response.json();
        pagesData = Array.isArray(data.pages) ? data.pages : [];
        totals = data.totals || { pages: pagesData.length, open_comments: 0, resolved_comments: 0, text_edits: 0 };
        summaryEl.textContent = t('canvas_pages_summary', {
          pages: totals.pages,
          open: totals.open_comments,
          edits: totals.text_edits,
        });
        renderGrid();
      } catch {
        statusEl.textContent = t('canvas_load_failed');
        statusEl.hidden = false;
      }
    }

    function openCanvas() {
      if (isOpen || navigating) return;
      isOpen = true;
      document.dispatchEvent(new Event('review:canvas'));
      document.documentElement.classList.add('review-canvas-open');
      canvas.hidden = false;
      canvas.style.transformOrigin = '50% 50%';
      toggleBtn.setAttribute('aria-expanded', 'true');

      if (!prefersReducedMotion() && typeof canvas.animate === 'function') {
        activeAnim?.cancel();
        activeAnim = canvas.animate(
          [
            { opacity: 0, transform: 'scale(1.12)' },
            { opacity: 1, transform: 'scale(1)' },
          ],
          { duration: 260, easing: TONEN_EASE_CSS },
        );
      }

      loadPages();
      closeBtn.focus({ preventScroll: true });
    }

    function closeCanvas({ restoreFocus = true } = {}) {
      if (!isOpen || navigating) return;
      isOpen = false;
      toggleBtn.setAttribute('aria-expanded', 'false');
      document.documentElement.classList.remove('review-canvas-open');

      const finish = () => {
        canvas.hidden = true;
        if (iframeObserver) iframeObserver.disconnect();
        if (restoreFocus) toggleBtn.focus({ preventScroll: true });
      };

      if (!prefersReducedMotion() && typeof canvas.animate === 'function') {
        activeAnim?.cancel();
        activeAnim = canvas.animate(
          [
            { opacity: 1, transform: 'scale(1)' },
            { opacity: 0, transform: 'scale(1.08)' },
          ],
          { duration: 180, easing: TONEN_EASE_CSS },
        );
        activeAnim.onfinish = finish;
      } else {
        finish();
      }
    }

    toggleBtn.addEventListener('click', () => (isOpen ? closeCanvas() : openCanvas()));
    boardOpenBtn?.addEventListener('click', () => openCanvas());
    closeBtn.addEventListener('click', () => closeCanvas());

    for (const eventName of ['review:editing', 'review:notes']) {
      document.addEventListener(eventName, () => {
        if (isOpen) closeCanvas({ restoreFocus: false });
      });
    }

    filterButtons.forEach(btn => {
      btn.addEventListener('click', () => {
        filter = btn.dataset.canvasFilter || 'all';
        filterButtons.forEach(other => other.setAttribute('aria-selected', String(other === btn)));
        renderGrid();
      });
    });

    deviceButtons.forEach(btn => {
      btn.addEventListener('click', () => {
        device = btn.dataset.canvasDevice === 'mobile' ? 'mobile' : 'desktop';
        deviceButtons.forEach(other => other.setAttribute('aria-pressed', String(other === btn)));
        renderGrid();
      });
    });

    searchInput?.addEventListener('input', () => {
      query = searchInput.value;
      renderGrid();
    });

    zoomInBtn?.addEventListener('click', () => zoomFromCenter(1.2));
    zoomOutBtn?.addEventListener('click', () => zoomFromCenter(1 / 1.2));
    fitBtn?.addEventListener('click', () => fitCanvas({ animate: true }));
    viewport.addEventListener('dblclick', event => {
      if (event.target.closest('button, input, a')) return;
      fitCanvas({ animate: true });
    });

    // Drag to pan on empty canvas space
    viewport.addEventListener('pointerdown', event => {
      if (event.button !== 0) return;
      if (event.target.closest('button, input, a')) return;
      dragging = {
        pointerId: event.pointerId,
        startX: event.clientX,
        startY: event.clientY,
        origPanX: panX,
        origPanY: panY,
      };
      viewport.classList.add('is-panning');
      viewport.setPointerCapture(event.pointerId);
    });

    viewport.addEventListener('pointermove', event => {
      if (!dragging || event.pointerId !== dragging.pointerId) return;
      panX = dragging.origPanX + (event.clientX - dragging.startX);
      panY = dragging.origPanY + (event.clientY - dragging.startY);
      applyTransform();
    });

    const endDrag = event => {
      if (!dragging || event.pointerId !== dragging.pointerId) return;
      dragging = null;
      viewport.classList.remove('is-panning');
      try { viewport.releasePointerCapture(event.pointerId); } catch { /* Optional */ }
    };
    viewport.addEventListener('pointerup', endDrag);
    viewport.addEventListener('pointercancel', endDrag);

    // Wheel: Ctrl/Meta + wheel (or trackpad pinch) zooms around cursor; regular wheel pans smoothly
    viewport.addEventListener('wheel', event => {
      if (!isOpen) return;
      event.preventDefault();
      if (event.ctrlKey || event.metaKey) {
        const factor = Math.exp(-event.deltaY * 0.0045);
        zoomAround(scale * factor, event.clientX, event.clientY);
      } else {
        panX -= event.deltaX;
        panY -= event.deltaY;
        applyTransform();
      }
    }, { passive: false });

    window.addEventListener('resize', () => {
      if (isOpen) fitCanvas();
    });

    document.addEventListener('keydown', event => {
      if (isOpen) {
        if (event.key === 'Escape') {
          event.preventDefault();
          event.stopImmediatePropagation();
          closeCanvas();
          return;
        }
        if (typing(event)) return;
        if (event.key === '+' || event.key === '=') {
          event.preventDefault();
          zoomFromCenter(1.2);
        } else if (event.key === '-') {
          event.preventDefault();
          zoomFromCenter(1 / 1.2);
        } else if (event.key === '0') {
          event.preventDefault();
          fitCanvas({ animate: true });
        } else if (event.key.toLowerCase() === 'o') {
          event.preventDefault();
          closeCanvas();
        }
        return;
      }

      if (!typing(event) && !event.repeat && event.key.toLowerCase() === 'o' && root.dataset.busy !== 'true' && root.dataset.expired !== 'true') {
        event.preventDefault();
        openCanvas();
      }
    }, true);
  });
}
