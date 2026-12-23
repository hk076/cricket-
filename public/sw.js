/**
 * HK Cricket SaaS — Hardened Service Worker (Phase 11 PWA)
 *
 * Security Invariants:
 * - Caches ONLY versioned static assets & `/offline.html`.
 * - NEVER caches `/api/*` responses (private OR live polling APIs), non-GET requests,
 *   or authenticated organizer/scorer HTML pages in shared Cache Storage.
 * - `notificationclick` restricts navigation strictly to same-origin paths.
 * - Supports `SKIP_WAITING` and `CLEAR_ALL_CACHES` (called on sign-out).
 */
'use strict';

var CACHE_VERSION = 'hk-cricket-static-v8';
var OFFLINE_URL = '/offline.html';

var STATIC_PRECACHE = [
  OFFLINE_URL,
  '/manifest.webmanifest',
  '/assets/css/theme.css',
  '/assets/css/theme-3d.css',
  '/assets/css/theme-pro.css',
  '/assets/css/theme-phase15.css',
  '/assets/js/stadium-3d.js',
  '/assets/js/i18n.js',
  '/assets/js/advanced-tools.js',
  '/assets/js/phase15-tools.js',
  '/assets/js/phase16-pro.js',
  '/assets/js/overlay.js',
  '/assets/js/pwa.js',
  '/assets/js/public_live.js',
  '/assets/js/scoring.js',
  '/assets/js/offline_scoring.js',
  '/assets/icons/icon.svg',
  '/assets/icons/icon-192.png',
  '/assets/icons/icon-512.png',
  '/assets/icons/apple-touch-icon.png'
];

var STATIC_PATH_PREFIXES = ['/assets/css/', '/assets/js/', '/assets/icons/', '/assets/images/'];
var EXACT_STATIC_PATHS = ['/offline.html', '/manifest.webmanifest'];

function isPrivateOrApiPath(pathname) {
  if (pathname.indexOf('/api/') === 0) return true;
  var blockedPrefixes = [
    '/admin',
    '/auction',
    '/officials',
    '/polls',
    '/app-settings',
    '/registrations',
    '/finances',
    '/director',
    '/dashboard',
    '/scoring',
    '/streaming',
    '/scorers',
    '/reports',
    '/overlay',
    '/organization',
    '/organizations',
    '/profile',
    '/platform',
    '/tournaments',
    '/teams',
    '/players',
    '/venues',
    '/fixtures',
    '/matches',
    '/points-table',
    '/statistics',
    '/awards',
    '/login',
    '/register',
    '/logout',
    '/forgot-password',
    '/reset-password',
    '/verify-email'
  ];
  for (var i = 0; i < blockedPrefixes.length; i++) {
    if (pathname === blockedPrefixes[i] || pathname.indexOf(blockedPrefixes[i] + '/') === 0) {
      return true;
    }
  }
  return false;
}

function isCacheableStaticAsset(url) {
  if (url.origin !== self.location.origin) return false;
  if (EXACT_STATIC_PATHS.indexOf(url.pathname) !== -1) return true;
  for (var i = 0; i < STATIC_PATH_PREFIXES.length; i++) {
    if (url.pathname.indexOf(STATIC_PATH_PREFIXES[i]) === 0) return true;
  }
  return false;
}

self.addEventListener('install', function (event) {
  event.waitUntil(
    caches.open(CACHE_VERSION).then(function (cache) {
      return Promise.all(
        STATIC_PRECACHE.map(function (assetUrl) {
          return cache.add(new Request(assetUrl, { cache: 'reload' })).catch(function () {
            // Do not fail entire install if a single optional asset is temporarily unavailable
            return null;
          });
        })
      );
    }).then(function () {
      return self.skipWaiting();
    })
  );
});

self.addEventListener('activate', function (event) {
  event.waitUntil(
    caches.keys().then(function (keys) {
      return Promise.all(
        keys.filter(function (key) {
          return key !== CACHE_VERSION;
        }).map(function (key) {
          return caches.delete(key);
        })
      );
    }).then(function () {
      return self.clients.claim();
    })
  );
});

self.addEventListener('fetch', function (event) {
  var req = event.request;

  // Never intercept non-GET requests (POST/PUT/DELETE/PATCH go straight to network)
  if (req.method !== 'GET') return;

  var url;
  try {
    url = new URL(req.url);
  } catch (e) {
    return;
  }

  // Only handle http/https same-origin requests
  if (url.origin !== self.location.origin) return;

  // CRITICAL: NEVER cache API requests (private or dynamic polling)
  if (url.pathname.indexOf('/api/') === 0) {
    return;
  }

  // Navigation requests (HTML pages): ALWAYS network-first, NEVER stored in Cache Storage.
  // Offline fallback serves the static `/offline.html` shell.
  if (req.mode === 'navigate') {
    event.respondWith(
      fetch(req).catch(function () {
        return caches.match(OFFLINE_URL);
      })
    );
    return;
  }

  // Private/auth paths: always bypass cache completely
  if (isPrivateOrApiPath(url.pathname)) {
    return;
  }

  // Static versioned assets: cache-first with safe background revalidation
  if (isCacheableStaticAsset(url)) {
    event.respondWith(
      caches.match(req).then(function (cached) {
        var fetchPromise = fetch(req).then(function (networkRes) {
          if (networkRes && networkRes.status === 200 && networkRes.type === 'basic') {
            var copy = networkRes.clone();
            caches.open(CACHE_VERSION).then(function (cache) {
              cache.put(req, copy);
            }).catch(function () {});
          }
          return networkRes;
        }).catch(function () {
          return cached || null;
        });

        return cached || fetchPromise;
      })
    );
  }
});

// Web Push Notification handler
self.addEventListener('push', function (event) {
  var payload = {
    title: 'HK Cricket SaaS',
    body: 'Match update available.',
    url: '/live',
    tag: 'hk-cricket-update'
  };

  if (event.data) {
    try {
      var parsed = event.data.json();
      if (parsed && typeof parsed === 'object') {
        if (parsed.title) payload.title = String(parsed.title).slice(0, 120);
        if (parsed.body) payload.body = String(parsed.body).slice(0, 240);
        if (parsed.url && typeof parsed.url === 'string' && parsed.url.charAt(0) === '/' && parsed.url.indexOf('//') !== 0 && parsed.url.indexOf('\\') === -1) {
          payload.url = parsed.url;
        }
        if (parsed.tag) payload.tag = String(parsed.tag).slice(0, 64);
      }
    } catch (e) {
      payload.body = String(event.data.text() || payload.body).slice(0, 240);
    }
  }

  event.waitUntil(
    self.registration.showNotification(payload.title, {
      body: payload.body,
      icon: '/assets/icons/icon-192.png',
      badge: '/assets/icons/icon-192.png',
      tag: payload.tag,
      renotify: false,
      data: { url: payload.url }
    })
  );
});

self.addEventListener('notificationclick', function (event) {
  event.notification.close();
  var targetPath = '/live';
  if (event.notification.data && typeof event.notification.data.url === 'string') {
    var candidate = event.notification.data.url;
    if (candidate.charAt(0) === '/' && candidate.indexOf('//') !== 0 && candidate.indexOf('\\') === -1) {
      targetPath = candidate;
    }
  }
  var absoluteTarget = new URL(targetPath, self.location.origin).href;

  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (clientList) {
      for (var i = 0; i < clientList.length; i++) {
        var client = clientList[i];
        if (client.url === absoluteTarget && 'focus' in client) {
          return client.focus();
        }
      }
      if (self.clients.openWindow) {
        return self.clients.openWindow(absoluteTarget);
      }
      return null;
    })
  );
});

// Control messages (skip waiting, clear caches on logout)
self.addEventListener('message', function (event) {
  var msg = event.data;
  if (!msg || typeof msg !== 'object') return;
  if (msg.type === 'SKIP_WAITING') {
    self.skipWaiting();
  } else if (msg.type === 'CLEAR_ALL_CACHES') {
    event.waitUntil(
      caches.keys().then(function (keys) {
        return Promise.all(keys.map(function (k) { return caches.delete(k); }));
      })
    );
  }
});
