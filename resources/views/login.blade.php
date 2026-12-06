<!doctype html>
<html lang="{{ $review->locale() }}">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <meta name="robots" content="noindex, nofollow" />
  <title>{{ $review->trans('ui.unlock_title') }} — {{ config('app.name', 'Laravel') }}</title>
  <link rel="stylesheet" href="{{ route('site-review.asset', ['file' => 'site-review.css', 'v' => $review->assetVersion('site-review.css')], false) }}" />
</head>
<body class="review-login-page">
  <main class="feedback review-login-shell" lang="{{ $review->locale() }}">
    <section class="review-dialog review-login-card" aria-labelledby="review-login-title">
      <form method="post" action="{{ $formAction }}" data-review-standalone-form>
        @csrf
        <input type="hidden" name="page" value="{{ $redirect }}" />
        <header class="review-panel-header review-unlock-header">
          <div class="review-unlock-heading">
            <span class="review-unlock-mark" aria-hidden="true">
              <svg viewBox="0 0 24 24"><path d="M16.86 3.49a2.1 2.1 0 1 1 2.97 2.97L7.5 18.79 3 20l1.21-4.5L16.86 3.49Z"/><path d="m15 5.5 3 3"/></svg>
            </span>
            <div>
              <h1 id="review-login-title">{{ $isInvite ? $review->trans('ui.invite_title') : $review->trans('ui.unlock_title') }}</h1>
              <p>{{ $isInvite ? $review->trans('ui.invite_subtitle') : $review->trans('ui.unlock_subtitle') }}</p>
            </div>
          </div>
        </header>

        <div class="review-unlock-fields">
          @if(!empty($inviteExpired))
            <p class="review-unlock-alert" role="alert">{{ $review->trans('errors.invite_invalid') }}</p>
          @endif

          <div class="review-field">
            <label for="review-login-name">{{ $review->trans('ui.your_name') }}</label>
            <div class="review-field-box" @if($errors->has('name')) data-invalid="true" @endif>
              <input
                id="review-login-name"
                name="name"
                value="{{ old('name', $prefillName) }}"
                autocomplete="name"
                maxlength="100"
                placeholder="{{ $review->trans('ui.your_name_placeholder') }}"
                autofocus
                required
              />
            </div>
          </div>

          @if(!$isInvite)
            <div class="review-field">
              <label for="review-login-password">{{ $review->trans('ui.password') }}</label>
              <div class="review-field-box review-password-field" @if($errors->has('password')) data-invalid="true" @endif>
                <input
                  id="review-login-password"
                  name="password"
                  type="password"
                  autocomplete="current-password"
                  maxlength="256"
                  placeholder="••••••••"
                  required
                />
                <button type="button" class="review-password-toggle" data-standalone-password-toggle aria-label="{{ $review->trans('ui.password_show') }}" aria-pressed="false">
                  <svg data-eye-open viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                  <svg data-eye-closed hidden viewBox="0 0 24 24" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-10-8-10-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 10 8 10 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><path d="m2 2 20 20"/></svg>
                </button>
              </div>
            </div>
          @endif

          @if($errors->any())
            <p class="review-unlock-alert" role="alert">{{ $errors->first() }}</p>
          @endif

          <button type="submit" class="review-primary review-unlock-submit">
            <span>{{ $isInvite ? $review->trans('ui.invite_start') : $review->trans('ui.sign_in') }}</span>
            <svg class="review-submit-arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-5-5 5 5-5 5"/></svg>
          </button>

          <p class="review-login-note">{{ $review->trans('ui.unlock_note') }}</p>
        </div>
      </form>
    </section>
  </main>
  <script>
    (function () {
      const nameInput = document.getElementById('review-login-name');
      const pwdInput = document.getElementById('review-login-password');
      const toggle = document.querySelector('[data-standalone-password-toggle]');
      try {
        if (nameInput && !nameInput.value) {
          const saved = localStorage.getItem('site-review-reviewer-name');
          if (saved) {
            nameInput.value = saved;
            if (pwdInput) pwdInput.focus();
          }
        }
        document.querySelector('[data-review-standalone-form]')?.addEventListener('submit', function () {
          if (nameInput?.value.trim()) {
            localStorage.setItem('site-review-reviewer-name', nameInput.value.trim());
            sessionStorage.setItem('site-review-just-unlocked', '1');
          }
        });
      } catch {}
      toggle?.addEventListener('click', function () {
        if (!pwdInput) return;
        const visible = pwdInput.type === 'password';
        pwdInput.type = visible ? 'text' : 'password';
        toggle.setAttribute('aria-pressed', String(visible));
        pwdInput.focus();
      });
    })();
  </script>
</body>
</html>
