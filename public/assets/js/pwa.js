/* Phase 11 — Progressive Web App Client Controller (HK COMPUTERS)
 * Strictly DOM-safe (zero innerHTML, outerHTML, document.write, eval, alert, or open).
 * Handles:
 *  - Service worker registration (/sw.js, scope '/')
 *  - In-app install prompt (beforeinstallprompt + iOS Safari Add to Home Screen guide)
 *  - Global offline/online status banner
 *  - Cache clearing on sign-out (/logout form submit)
 *  - Optional Web Push notification subscription toggle (reuses /api/v1/push/*)
 */
(function () {
  'use strict';

  var deferredPrompt = null;
  var swRegistration = null;

  function isStandalone() {
    var mql = window.matchMedia && window.matchMedia('(display-mode: standalone)').matches;
    return Boolean(mql || window.navigator.standalone === true);
  }

  function isIosSafari() {
    var ua = String(window.navigator.userAgent || '').toLowerCase();
    var isIos = /iphone|ipad|ipod/.test(ua);
    var isSafari = /safari/.test(ua) && !/crios|fxios|edgios|opios/.test(ua);
    return isIos && isSafari;
  }

  function readCsrf() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? String(meta.getAttribute('content') || '') : '';
  }

  function urlBase64ToUint8Array(base64String) {
    var padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    var base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    var rawData = window.atob(base64);
    var outputArray = new Uint8Array(rawData.length);
    for (var i = 0; i < rawData.length; i += 1) {
      outputArray[i] = rawData.charCodeAt(i);
    }
    return outputArray;
  }

  function setInstallButtonsVisible(visible) {
    document.querySelectorAll('[data-pwa-install]').forEach(function (btn) {
      if (visible && !isStandalone()) {
        btn.classList.remove('d-none');
      } else {
        btn.classList.add('d-none');
      }
    });
  }

  function clearNode(el) {
    while (el.firstChild) {
      el.removeChild(el.firstChild);
    }
  }

  function makeEl(tag, className, text) {
    var el = document.createElement(tag);
    if (className) el.className = className;
    if (text !== undefined && text !== null) el.textContent = String(text);
    return el;
  }

  function showIosInstallGuide() {
    var existing = document.getElementById('hkIosInstallModal');
    if (existing) {
      existing.classList.remove('d-none');
      return;
    }

    var backdrop = makeEl('div', 'hk-ios-modal-backdrop');
    backdrop.id = 'hkIosInstallModal';
    backdrop.setAttribute('role', 'dialog');
    backdrop.setAttribute('aria-modal', 'true');
    backdrop.setAttribute('aria-label', 'Install HK Cricket App');

    var dialog = makeEl('div', 'hk-ios-modal-card');
    var header = makeEl('div', 'd-flex align-items-center justify-content-between mb-2');
    header.appendChild(makeEl('h2', 'h6 fw-bold mb-0 hk-text-primary', 'Install HK Cricket on iOS'));
    var closeBtn = makeEl('button', 'btn btn-sm btn-outline-secondary', 'Close');
    closeBtn.type = 'button';
    closeBtn.addEventListener('click', function () {
      backdrop.classList.add('d-none');
    });
    header.appendChild(closeBtn);
    dialog.appendChild(header);

    var intro = makeEl('p', 'small text-muted mb-2', 'Add this app to your Home Screen for full-screen scoring and instant match access:');
    dialog.appendChild(intro);

    var list = makeEl('ol', 'small mb-0 ps-3');
    list.appendChild(makeEl('li', 'mb-1', 'Tap the Share button in Safari toolbar.'));
    list.appendChild(makeEl('li', 'mb-1', 'Scroll down and choose "Add to Home Screen".'));
    list.appendChild(makeEl('li', '', 'Tap "Add" in the top-right corner.'));
    dialog.appendChild(list);

    backdrop.appendChild(dialog);
    backdrop.addEventListener('click', function (e) {
      if (e.target === backdrop) backdrop.classList.add('d-none');
    });
    document.body.appendChild(backdrop);
  }

  function bindInstallButtons() {
    document.querySelectorAll('[data-pwa-install]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (deferredPrompt) {
          deferredPrompt.prompt();
          deferredPrompt.userChoice.then(function () {
            deferredPrompt = null;
            setInstallButtonsVisible(false);
          });
          return;
        }
        if (isIosSafari()) {
          showIosInstallGuide();
        }
      });
    });

    if (isIosSafari() && !isStandalone()) {
      setInstallButtonsVisible(true);
    }
  }

  function ensureOfflineBanner() {
    var banner = document.getElementById('hkOfflineBanner');
    if (!banner) {
      banner = makeEl('div', 'hk-offline-banner d-none', 'You are offline — showing cached static assets. Scorer deliveries queue safely in IndexedDB.');
      banner.id = 'hkOfflineBanner';
      banner.setAttribute('role', 'status');
      banner.setAttribute('aria-live', 'polite');
      document.body.insertBefore(banner, document.body.firstChild);
    }
    if (navigator.onLine) {
      banner.classList.add('d-none');
    } else {
      banner.classList.remove('d-none');
    }
  }

  function bindLogoutCacheClear() {
    document.querySelectorAll('form[action="/logout"]').forEach(function (form) {
      form.addEventListener('submit', function () {
        if (navigator.serviceWorker && navigator.serviceWorker.controller) {
          navigator.serviceWorker.controller.postMessage({ type: 'CLEAR_ALL_CACHES' });
        }
      });
    });
  }

  function showUpdateBanner(waitingWorker) {
    var existing = document.getElementById('hkSwUpdateBanner');
    if (existing) return;
    var bar = makeEl('div', 'hk-sw-update-banner');
    bar.id = 'hkSwUpdateBanner';
    bar.appendChild(makeEl('span', 'small fw-semibold', 'A new version of HK Cricket is available.'));
    var btn = makeEl('button', 'btn hk-btn-accent btn-sm', 'Update');
    btn.type = 'button';
    btn.addEventListener('click', function () {
      waitingWorker.postMessage({ type: 'SKIP_WAITING' });
      window.location.reload();
    });
    bar.appendChild(btn);
    document.body.appendChild(bar);
  }

  function registerServiceWorker() {
    if (!('serviceWorker' in navigator)) return;
    navigator.serviceWorker.register('/sw.js', { scope: '/' })
      .then(function (reg) {
        swRegistration = reg;
        if (reg.waiting) {
          showUpdateBanner(reg.waiting);
        }
        reg.addEventListener('updatefound', function () {
          var newWorker = reg.installing;
          if (!newWorker) return;
          newWorker.addEventListener('statechange', function () {
            if (newWorker.state === 'installed' && navigator.serviceWorker.controller) {
              showUpdateBanner(newWorker);
            }
          });
        });
        initPushToggle();
      })
      .catch(function () {
        // Progressive enhancement: never break page UX if SW registration fails.
      });
  }

  function initPushToggle() {
    var btn = document.getElementById('hkPushToggleBtn');
    if (!btn) return;
    if (!('Notification' in window) || !('PushManager' in window) || !swRegistration) {
      btn.classList.add('d-none');
      return;
    }

    var csrf = readCsrf();
    var vapidPublicKey = '';
    var subscribed = false;

    function renderButton(label, disabled, active) {
      clearNode(btn);
      btn.textContent = label;
      btn.disabled = Boolean(disabled);
      btn.classList.toggle('hk-btn-accent', Boolean(active));
      btn.classList.toggle('btn-outline-secondary', !active);
    }

    fetch('/api/v1/push/status', {
      method: 'GET',
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json' }
    })
      .then(function (res) {
        if (!res.ok) {
          btn.classList.add('d-none');
          return null;
        }
        return res.json();
      })
      .then(function (json) {
        if (!json || !json.data) return;
        var st = json.data;
        if (!st.vapid_configured || !st.vapid_public_key) {
          btn.classList.add('d-none');
          return;
        }
        vapidPublicKey = String(st.vapid_public_key);
        btn.classList.remove('d-none');
        return swRegistration.pushManager.getSubscription().then(function (sub) {
          subscribed = Boolean(sub);
          renderButton(subscribed ? 'Alerts On' : 'Enable Alerts', false, subscribed);
        });
      })
      .catch(function () {
        btn.classList.add('d-none');
      });

    btn.addEventListener('click', function () {
      if (!vapidPublicKey || !swRegistration) return;
      btn.disabled = true;

      if (subscribed) {
        swRegistration.pushManager.getSubscription()
          .then(function (sub) {
            if (!sub) return null;
            var endpoint = sub.endpoint;
            return sub.unsubscribe().then(function () {
              return fetch('/api/v1/push/unsubscribe', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                  'Content-Type': 'application/json',
                  'Accept': 'application/json',
                  'X-CSRF-Token': csrf
                },
                body: JSON.stringify({ endpoint: endpoint })
              });
            });
          })
          .then(function () {
            subscribed = false;
            renderButton('Enable Alerts', false, false);
          })
          .catch(function () {
            renderButton('Alerts On', false, true);
          });
        return;
      }

      Notification.requestPermission()
        .then(function (permission) {
          if (permission !== 'granted') {
            renderButton('Alerts Blocked', false, false);
            return null;
          }
          return swRegistration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: urlBase64ToUint8Array(vapidPublicKey)
          });
        })
        .then(function (sub) {
          if (!sub) return null;
          var json = sub.toJSON ? sub.toJSON() : {};
          return fetch('/api/v1/push/subscribe', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
              'Content-Type': 'application/json',
              'Accept': 'application/json',
              'X-CSRF-Token': csrf
            },
            body: JSON.stringify({
              endpoint: sub.endpoint,
              keys: json.keys || {},
              device_label: isIosSafari() ? 'iOS Safari' : 'Web Browser'
            })
          }).then(function (res) {
            if (res.ok) {
              subscribed = true;
              renderButton('Alerts On', false, true);
            } else {
              renderButton('Enable Alerts', false, false);
            }
          });
        })
        .catch(function () {
          renderButton('Enable Alerts', false, false);
        });
    });
  }

  window.addEventListener('beforeinstallprompt', function (event) {
    event.preventDefault();
    deferredPrompt = event;
    setInstallButtonsVisible(true);
  });

  window.addEventListener('appinstalled', function () {
    deferredPrompt = null;
    setInstallButtonsVisible(false);
  });

  window.addEventListener('online', ensureOfflineBanner);
  window.addEventListener('offline', ensureOfflineBanner);

  document.addEventListener('DOMContentLoaded', function () {
    ensureOfflineBanner();
    bindInstallButtons();
    bindLogoutCacheClear();
    registerServiceWorker();
  });
})();
