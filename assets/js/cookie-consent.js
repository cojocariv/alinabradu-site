(function () {
  'use strict';

  const STORAGE_KEY = 'ab_cookie_consent';
  const COOKIE_NAME = 'ab_cookie_consent';
  const MAX_AGE = 365 * 24 * 60 * 60;

  function readCookie() {
    const match = document.cookie.match(new RegExp('(?:^|; )' + COOKIE_NAME + '=([^;]*)'));
    return match ? decodeURIComponent(match[1]) : null;
  }

  function getConsent() {
    try {
      const stored = localStorage.getItem(STORAGE_KEY);
      if (stored === 'all' || stored === 'essential') {
        return stored;
      }
    } catch (_) {
      /* ignore */
    }
    const fromCookie = readCookie();
    if (fromCookie === 'all' || fromCookie === 'essential') {
      return fromCookie;
    }
    return null;
  }

  function setConsent(level) {
    try {
      localStorage.setItem(STORAGE_KEY, level);
    } catch (_) {
      /* ignore */
    }
    document.cookie =
      COOKIE_NAME +
      '=' +
      encodeURIComponent(level) +
      '; path=/; max-age=' +
      MAX_AGE +
      '; SameSite=Lax';
    document.documentElement.dataset.cookieConsent = level;
    applyConsent(level);
    hideBanner();
    window.dispatchEvent(new CustomEvent('cookieconsent', { detail: { level: level } }));
  }

  function loadGoogleFonts() {
    // Fonturile sunt găzduite local (assets/css/fonts.css), deci nu mai încărcăm nimic de la Google.
  }

  function applyConsent(level) {
    if (level === 'all') {
      loadGoogleFonts();
    }
  }

  window.hasFunctionalConsent = function () {
    return getConsent() === 'all';
  };

  function showBanner() {
    const el = document.getElementById('cookie-consent');
    if (!el) {
      return;
    }
    el.hidden = false;
    el.removeAttribute('aria-hidden');
    el.classList.add('cookie-consent--visible');
  }

  function hideBanner() {
    const el = document.getElementById('cookie-consent');
    if (!el) {
      return;
    }
    el.classList.remove('cookie-consent--visible');
    el.hidden = true;
    el.setAttribute('aria-hidden', 'true');
  }

  function bindControls() {
    document.querySelectorAll('[data-cookie-accept]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const value = btn.getAttribute('data-cookie-accept') === 'all' ? 'all' : 'essential';
        setConsent(value);
      });
    });

    document.addEventListener('click', function (e) {
      const settingsBtn = e.target.closest('[data-cookie-settings]');
      if (!settingsBtn) {
        return;
      }
      e.preventDefault();
      showBanner();
    });
  }

  function init() {
    bindControls();
    const existing = getConsent();
    if (existing) {
      document.documentElement.dataset.cookieConsent = existing;
      applyConsent(existing);
      return;
    }
    showBanner();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
