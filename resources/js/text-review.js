import { applyReviewerColor, dateLocale, initials, isSharedCopy, onReady, pageLabel, pushUndoAction, rememberReviewer, reviewBusy, reviewerName, reviewFetch, reviewMode, reviewToast, t, triggerUndo, typing } from './review-ui';

export function initTextReview() {
  onReady(() => {
    const root = document.querySelector('[data-feedback]');
    if (!root) return;
    const $ = selector => root.querySelector(selector);
    const editButton = $('[data-review-edit]');
    const historyButton = $('[data-review-history]');
    const editor = $('[data-review-editor]');
    const form = $('[data-review-form]');
    const restoreBtn = $('[data-review-restore-original]');
    const status = $('[data-review-status]');
    const log = $('[data-review-log]');
    const logStatus = $('[data-review-log-status]');
    const historyList = $('[data-review-changes]');
    const more = $('[data-review-more]');
    let editing = false;
    let target = null;
    let version = 0;
    let conflict = null;
    let saving = false;
    let historyPage = 1;
    let historyRequest = 0;
    let positionFrame;
    const tabStops = new Map();

    // Auto-hide the Text mode button on pages without any <x-review::text> elements
    const hasEditableCopy = document.querySelectorAll('[data-copy-key]').length > 0;
    if (!hasEditableCopy && editButton) {
      editButton.hidden = true;
      root.dataset.noTextEdit = 'true';
    }

    function applyCopyKeyToDom(key, body, nextVersion) {
      document.querySelectorAll('[data-copy-key]').forEach(el => {
        if (el.dataset.copyKey === key) {
          el.textContent = body;
          if (nextVersion !== undefined && nextVersion !== null) {
            el.dataset.copyVersion = String(nextVersion);
          }
        }
      });
    }

    async function revertKey(key, { body = null, restoreOriginal = false, page = location.pathname, token = null } = {}) {
      const revertBase = editor.dataset.revertUrl;
      const payload = { page };
      if (body !== null) payload.body = body;
      if (restoreOriginal) payload.restore_original = true;
      if (token) payload.token = token;

      const response = await reviewFetch(`${revertBase}/${encodeURIComponent(key)}/revert`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });
      if (response.status === 401) {
        document.dispatchEvent(new Event('review:expired'));
        return null;
      }
      if (!response.ok) return null;
      const data = await response.json();
      applyCopyKeyToDom(key, data.body, data.version);
      document.dispatchEvent(new Event('review:saved'));
      return data;
    }

    function registerTextUndo({ key, previousBody, nextBody, page, token }) {
      if (previousBody === null || previousBody === undefined || previousBody === nextBody) return;
      pushUndoAction({
        undo: async () => {
          const result = await revertKey(key, { body: previousBody, page, token });
          return Boolean(result);
        },
        redo: async () => {
          const result = await revertKey(key, { body: nextBody, page, token });
          return Boolean(result);
        },
      });
    }

    form.elements.body.addEventListener('keydown', event => {
      if ((event.metaKey || event.ctrlKey) && event.key === 'Enter') {
        event.preventDefault();
        form.requestSubmit();
      }
    });

    function setEditing(enabled) {
      if (enabled && !hasEditableCopy) return;
      editing = enabled;
      document.documentElement.classList.toggle('review-editing', enabled);
      editButton.setAttribute('aria-pressed', String(enabled));
      $('[data-review-hint]').hidden = !enabled;
      if (enabled) {
        closeHistory();
        document.dispatchEvent(new Event('review:editing'));
        document.querySelectorAll('[data-copy-key]').forEach(el => {
          tabStops.set(el, el.getAttribute('tabindex'));
          el.tabIndex = 0;
        });
      } else {
        tabStops.forEach((value, el) => (value === null ? el.removeAttribute('tabindex') : el.setAttribute('tabindex', value)));
        tabStops.clear();
      }
      reviewMode(enabled ? 'text' : 'cursor');
    }

    function positionEditor() {
      positionFrame = null;
      if (!editor.open || !target) return;
      const rect = target.getBoundingClientRect();
      const width = editor.offsetWidth;
      const height = editor.offsetHeight;
      const left = rect.right + width + 24 < innerWidth ? rect.right + 14 : rect.left - width - 14;
      editor.style.left = `${Math.max(12, Math.min(innerWidth - width - 12, left))}px`;
      editor.style.top = `${Math.max(12, Math.min(innerHeight - height - 64, rect.top))}px`;
    }

    function schedulePosition() {
      if (!positionFrame) positionFrame = requestAnimationFrame(positionEditor);
    }

    function syncRestoreButton(el) {
      if (!restoreBtn) return;
      const original = el?.dataset?.copyOriginal;
      const current = el?.textContent?.trim() ?? '';
      restoreBtn.hidden = !original || original.trim() === current;
    }

    function openEditor(el) {
      if (editor.open) {
        if (el === target) { form.elements.body.focus(); return; }
        if (saving || conflict || form.elements.body.value.trim() !== target.textContent.trim()) {
          status.textContent = t('unsaved_switch_warning');
          form.elements.body.focus();
          return;
        }
        target?.removeAttribute('data-review-selected');
      }
      target = el;
      target.setAttribute('data-review-selected', '');
      version = Number(el.dataset.copyVersion);
      conflict = null;
      $('[data-review-conflict]').hidden = true;
      $('[data-review-context]').textContent = isSharedCopy(el)
        ? t('shared_copy_context')
        : `“${el.textContent.trim().slice(0, 90)}”`;
      form.elements.body.value = el.textContent.trim();
      syncRestoreButton(el);
      rememberReviewer(reviewerName());
      status.textContent = '';
      $('[data-review-hint]').hidden = true;
      if (!editor.open) editor.show();
      positionEditor();
      form.elements.body.focus({ preventScroll: true });
    }

    function closeEditor() {
      if (saving) return;
      editor.close();
      target?.removeAttribute('data-review-selected');
      $('[data-review-hint]').hidden = !editing;
      target?.focus({ preventScroll: true });
    }

    function closeHistory() {
      log.close();
      historyButton.setAttribute('aria-expanded', 'false');
    }

    function browse() {
      if (saving) return;
      if (editor.open) closeEditor();
      closeHistory();
      setEditing(false);
    }

    editButton.addEventListener('click', () => {
      if (saving || !hasEditableCopy) return;
      if (editor.open) closeEditor();
      setEditing(!editing);
    });
    $('[data-review-stop]').addEventListener('click', () => { browse(); editButton.focus(); });
    document.addEventListener('review:notes', browse);
    document.addEventListener('review:cursor', browse);
    document.addEventListener('review:canvas', browse);
    window.addEventListener('scroll', schedulePosition, { passive: true });
    window.addEventListener('resize', schedulePosition);
    new ResizeObserver(schedulePosition).observe(editor);

    document.addEventListener('click', event => {
      if (!editing || root.contains(event.target)) return;
      const el = event.target.closest('[data-copy-key]');
      if (!el) return;
      event.preventDefault();
      event.stopImmediatePropagation();
      openEditor(el);
    }, true);

    document.addEventListener('keydown', event => {
      if (!typing(event) && !saving && !event.repeat && event.key.toLowerCase() === 't') {
        if (!hasEditableCopy) return;
        event.preventDefault();
        editButton.click();
        return;
      }
      if (editor.open || log.open) {
        if (event.key === 'Escape') {
          event.preventDefault();
          event.stopImmediatePropagation();
          if (editor.open) closeEditor();
          else { closeHistory(); historyButton.focus(); }
        }
        return;
      }
      if (!editing) return;
      if (event.key === 'Escape') { setEditing(false); editButton.focus(); }
      if (event.key === 'Enter' && event.target.matches('[data-copy-key]')) {
        event.preventDefault();
        event.stopImmediatePropagation();
        openEditor(event.target);
      }
    }, true);

    editor.addEventListener('cancel', event => { event.preventDefault(); closeEditor(); });
    root.querySelectorAll('[data-review-close]').forEach(button => button.addEventListener('click', closeEditor));

    $('[data-review-reload]').addEventListener('click', () => {
      if (!conflict || saving) return;
      form.elements.body.value = conflict.body;
      version = conflict.version;
      target.textContent = conflict.body;
      target.dataset.copyVersion = conflict.version;
      syncRestoreButton(target);
      conflict = null;
      $('[data-review-conflict]').hidden = true;
      status.textContent = t('latest_loaded');
      form.elements.body.focus();
    });

    restoreBtn?.addEventListener('click', async () => {
      if (saving || !target) return;
      const key = target.dataset.copyKey;
      const token = target.dataset.copyToken || null;
      saving = true;
      reviewBusy(true);
      form.querySelectorAll('button, textarea').forEach(el => { el.disabled = true; });
      status.textContent = t('saving');
      try {
        const data = await revertKey(key, { restoreOriginal: true, page: location.pathname, token });
        if (!data) throw new Error(t('text_error_generic'));
        registerTextUndo({
          key,
          previousBody: data.previous_body,
          nextBody: data.body,
          page: location.pathname,
          token,
        });
        saving = false;
        closeEditor();
        reviewToast(t('restored_original_toast'), {
          actionLabel: t('undo_action'),
          duration: 6000,
          onAction: () => triggerUndo(),
        });
      } catch (error) {
        status.textContent = error instanceof TypeError ? t('text_error_network') : error.message;
      } finally {
        saving = false;
        reviewBusy(false);
        form.querySelectorAll('button, textarea').forEach(el => { el.disabled = false; });
        schedulePosition();
      }
    });

    form.addEventListener('submit', async event => {
      event.preventDefault();
      if (saving || !target) return;
      if (conflict) { status.textContent = t('conflict_copy_first'); return; }
      const body = form.elements.body.value.trim();
      const name = reviewerName();
      if (!body || !name) { status.textContent = !name ? t('reauth_for_edit') : t('text_required'); return; }
      const key = target.dataset.copyKey;
      const token = target.dataset.copyToken || null;
      saving = true;
      reviewBusy(true);
      form.querySelectorAll('button, textarea').forEach(el => { el.disabled = true; });
      status.textContent = t('saving');
      try {
        const payload = { page: location.pathname, name, body, version };
        if (token) payload.token = token;
        const response = await reviewFetch(`${editor.dataset.saveUrl}/${encodeURIComponent(key)}`, {
          method: 'PATCH',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload),
        });
        const data = await response.json().catch(() => ({}));
        if (response.status === 409) {
          conflict = data;
          $('[data-review-latest]').textContent = data.body;
          $('[data-review-conflict]').hidden = false;
          throw new Error(t('conflict_error'));
        }
        if (!response.ok) {
          if (response.status === 401) document.dispatchEvent(new Event('review:expired'));
          const messages = {
            401: t('text_error_401'),
            404: t('text_error_404'),
            419: t('text_error_419'),
            429: t('text_error_429'),
          };
          throw new Error(messages[response.status] || (data.errors ? Object.values(data.errors).flat().join(' ') : t('text_error_generic')));
        }
        applyCopyKeyToDom(key, data.body, data.version);
        rememberReviewer(name);
        document.dispatchEvent(new Event('review:saved'));
        registerTextUndo({
          key,
          previousBody: data.previous_body,
          nextBody: data.body,
          page: location.pathname,
          token,
        });
        saving = false;
        closeEditor();
        $('[data-review-hint-text]').textContent = t('edit_next_hint');
        const hasChanged = data.previous_body !== undefined && data.previous_body !== data.body;
        reviewToast(t('text_saved_toast'), hasChanged ? {
          actionLabel: t('undo_action'),
          duration: 6000,
          onAction: () => triggerUndo(),
        } : {});
      } catch (error) {
        status.textContent = error instanceof TypeError ? t('text_error_network') : error.message;
      } finally {
        saving = false;
        reviewBusy(false);
        form.querySelectorAll('button, textarea').forEach(el => { el.disabled = false; });
        schedulePosition();
      }
    });

    const textElement = (tag, text, className) => {
      const el = document.createElement(tag);
      el.textContent = text;
      if (className) el.className = className;
      return el;
    };

    async function loadHistory(reset = true) {
      const request = ++historyRequest;
      if (reset) { historyPage = 1; historyList.replaceChildren(); }
      const requestedPage = historyPage;
      more.hidden = true;
      logStatus.textContent = t('history_loading');
      const url = new URL(log.dataset.url, location.origin);
      if ($('[data-review-scope]').value === 'page') url.searchParams.set('page', location.pathname);
      url.searchParams.set('changes_page', requestedPage);
      try {
        const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
        if (!response.ok) throw new Error(response.status === 404 ? t('error_404_disabled') : t('history_load_failed'));
        const data = await response.json();
        if (request !== historyRequest) return;
        const labels = {
          text_updated: t('kind_text_updated'),
          text_reverted: t('kind_text_reverted'),
          comment_created: t('kind_comment_created'),
          comment_replied: t('kind_comment_replied'),
          comment_updated: t('kind_comment_updated'),
          comment_moved: t('kind_comment_moved'),
          comment_resolved: t('kind_comment_resolved'),
          comment_reopened: t('kind_comment_reopened'),
          comment_deleted: t('kind_comment_deleted'),
        };
        const diffMeta = {
          text_updated: { before: [t('diff_before'), 'before'], after: [t('diff_after'), 'after'] },
          text_reverted: { before: [t('diff_before'), 'before'], after: [t('diff_after'), 'after'] },
          comment_created: { after: [t('diff_comment'), 'note'] },
          comment_replied: { after: [t('diff_reply'), 'note'] },
          comment_updated: { before: [t('diff_comment_before'), 'before'], after: [t('diff_comment_after'), 'after'] },
          comment_moved: { before: [t('diff_spot_before'), 'before'], after: [t('diff_spot_after'), 'after'] },
          comment_resolved: { after: [t('diff_comment'), 'after'] },
          comment_reopened: { after: [t('diff_comment'), 'note'] },
          comment_deleted: { before: [t('diff_comment'), 'before'] },
        };
        const locale = dateLocale();
        data.data.forEach(change => {
          const item = textElement('li', '', 'review-change');
          const date = new Date(change.created_at.endsWith('Z') ? change.created_at : change.created_at.replace(' ', 'T') + 'Z');
          const heading = textElement('div', '', 'review-change-heading');
          const meta = textElement('div', '');
          meta.append(textElement('h3', labels[change.kind] || change.kind), textElement('p', `${change.name} · ${date.toLocaleString(locale, { dateStyle: 'medium', timeStyle: 'short' })}`, 'review-change-meta'));
          heading.append(applyReviewerColor(textElement('span', initials(change.name), 'review-avatar'), change.name), meta);

          if ((change.kind === 'text_updated' || change.kind === 'text_reverted') && typeof change.before === 'string' && change.before !== '') {
            const revertBtn = textElement('button', t('restore_previous'), 'review-change-revert');
            revertBtn.type = 'button';
            revertBtn.addEventListener('click', async () => {
              revertBtn.disabled = true;
              const matchingEl = document.querySelector(`[data-copy-key="${CSS.escape(change.target)}"]`);
              const token = matchingEl?.dataset?.copyToken || null;
              const result = await revertKey(change.target, {
                body: change.before,
                page: change.page === '*' ? location.pathname : change.page,
                token,
              });
              if (result) {
                registerTextUndo({
                  key: change.target,
                  previousBody: result.previous_body,
                  nextBody: result.body,
                  page: change.page === '*' ? location.pathname : change.page,
                  token,
                });
                reviewToast(t('restored_previous_toast'), {
                  actionLabel: t('undo_action'),
                  duration: 6000,
                  onAction: () => triggerUndo(),
                });
                loadHistory(true);
              } else {
                revertBtn.disabled = false;
                reviewToast(t('text_error_generic'));
              }
            });
            heading.append(revertBtn);
          }

          const pageText = change.page === '*' ? t('shared_pages_label') : pageLabel(change.page);
          item.append(heading, textElement('p', pageText, 'review-change-meta'));
          const kindDiff = diffMeta[change.kind] || diffMeta.text_updated;
          for (const field of ['before', 'after']) {
            if (change[field] === null) continue;
            const [label, tone] = kindDiff[field] || [field === 'before' ? t('diff_before') : t('diff_after'), field];
            const block = textElement('div', '', `review-diff review-diff-${tone}`);
            block.append(textElement('strong', label), textElement('p', change[field]));
            item.append(block);
          }
          historyList.append(item);
        });
        historyPage = requestedPage + 1;
        more.hidden = data.current_page >= data.last_page;
        logStatus.textContent = data.total
          ? t(data.total === 1 ? 'change_singular' : 'change_plural', { count: data.total })
          : t('history_empty');
      } catch (error) {
        if (request !== historyRequest) return;
        logStatus.textContent = error instanceof TypeError ? t('history_offline') : error.message;
        more.hidden = requestedPage === 1;
      }
    }

    historyButton.addEventListener('click', () => {
      if (saving) return;
      if (log.open) { closeHistory(); return; }
      if (editor.open) closeEditor();
      setEditing(false);
      document.dispatchEvent(new Event('review:editing'));
      log.show();
      historyButton.setAttribute('aria-expanded', 'true');
      loadHistory();
    });
    $('[data-review-log-close]').addEventListener('click', () => { closeHistory(); historyButton.focus(); });
    $('[data-review-scope]').addEventListener('change', () => loadHistory());
    $('[data-review-log-refresh]').addEventListener('click', () => loadHistory());
    more.addEventListener('click', () => loadHistory(false));
  });
}
