/**
 * HK Cricket Live — Phase 15 Pro Tools JS
 * Strictly DOM-safe: ZERO innerHTML, outerHTML, document.write, eval, alert, or open.
 * Features:
 *  - Global Light / Dark / Sunlight High-Contrast Theme Switcher
 *  - 1-Tap WhatsApp Score Share Button Builder
 *  - Pure SVG Run Worm Chart, Win Probability Curve & Partnership Bars
 *  - Live Fan Poll Voting (CSRF safe)
 *  - Web Audio API Sound Effects (Coin Toss, Sold Hammer, Boundary, Wicket)
 *  - Sponsor Impression Tracking Beacon
 */
(function () {
  'use strict';

  var THEME_KEY = 'hk_cricket_theme';
  var THEME_ORDER = ['light', 'dark', 'sun'];
  var THEME_LABELS = { light: '☀', dark: '🌙', sun: '⚡' };
  var THEME_TITLES = { light: 'Theme: Light (tap for Dark)', dark: 'Theme: Dark (tap for Sunlight Outdoor)', sun: 'Theme: Sunlight High-Contrast (tap for Light)' };

  function readCsrf() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? String(meta.getAttribute('content') || '') : '';
  }

  function applyTheme(theme) {
    if (THEME_ORDER.indexOf(theme) === -1) theme = 'light';
    document.documentElement.setAttribute('data-hk-theme', theme);
    try { window.localStorage.setItem(THEME_KEY, theme); } catch (e) {}
    document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
      btn.textContent = THEME_LABELS[theme] || '☀';
      btn.setAttribute('title', THEME_TITLES[theme] || 'Switch Theme');
    });
  }

  function initThemeSwitcher() {
    var saved = 'light';
    try { saved = window.localStorage.getItem(THEME_KEY) || 'light'; } catch (e) {}
    applyTheme(saved);
    document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var cur = document.documentElement.getAttribute('data-hk-theme') || 'light';
        var next = THEME_ORDER[(THEME_ORDER.indexOf(cur) + 1) % THEME_ORDER.length];
        applyTheme(next);
      });
    });
  }

  function playSound(kind) {
    try {
      var Ctx = window.AudioContext || window.webkitAudioContext;
      if (!Ctx) return;
      var ctx = new Ctx();
      var osc = ctx.createOscillator();
      var gain = ctx.createGain();
      osc.connect(gain);
      gain.connect(ctx.destination);
      var now = ctx.currentTime;
      if (kind === 'sold') {
        osc.type = 'triangle';
        osc.frequency.setValueAtTime(523, now);
        osc.frequency.exponentialRampToValueAtTime(784, now + 0.14);
        gain.gain.setValueAtTime(0.18, now);
        gain.gain.exponentialRampToValueAtTime(0.001, now + 0.35);
        osc.start(now); osc.stop(now + 0.36);
      } else if (kind === 'toss') {
        osc.type = 'sine';
        osc.frequency.setValueAtTime(980, now);
        osc.frequency.exponentialRampToValueAtTime(1480, now + 0.12);
        gain.gain.setValueAtTime(0.14, now);
        gain.gain.exponentialRampToValueAtTime(0.001, now + 0.25);
        osc.start(now); osc.stop(now + 0.26);
      } else if (kind === 'six' || kind === 'four') {
        osc.type = 'triangle';
        osc.frequency.setValueAtTime(kind === 'six' ? 660 : 540, now);
        osc.frequency.exponentialRampToValueAtTime(kind === 'six' ? 990 : 720, now + 0.18);
        gain.gain.setValueAtTime(0.12, now);
        gain.gain.exponentialRampToValueAtTime(0.001, now + 0.28);
        osc.start(now); osc.stop(now + 0.29);
      } else {
        osc.type = 'sawtooth';
        osc.frequency.setValueAtTime(220, now);
        osc.frequency.exponentialRampToValueAtTime(130, now + 0.22);
        gain.gain.setValueAtTime(0.12, now);
        gain.gain.exponentialRampToValueAtTime(0.001, now + 0.25);
        osc.start(now); osc.stop(now + 0.26);
      }
    } catch (e) {}
  }

  function clearEl(el) {
    while (el.firstChild) el.removeChild(el.firstChild);
  }

  function svgEl(tag, attrs) {
    var el = document.createElementNS('http://www.w3.org/2000/svg', tag);
    if (attrs) {
      Object.keys(attrs).forEach(function (k) {
        el.setAttribute(k, String(attrs[k]));
      });
    }
    return el;
  }

  function renderWormChart(container, series) {
    if (!container) return;
    clearEl(container);
    if (!Array.isArray(series) || series.length === 0) {
      var msg = document.createElement('div');
      msg.className = 'small text-muted py-3 text-center';
      msg.textContent = 'Run Worm chart will appear once overs are recorded.';
      container.appendChild(msg);
      return;
    }
    var maxOver = 1;
    var maxRuns = 10;
    series.forEach(function (s) {
      (s.overs || []).forEach(function (pt) {
        if (pt.over > maxOver) maxOver = pt.over;
        if (pt.runs > maxRuns) maxRuns = pt.runs;
      });
    });

    var W = 560, H = 210, padL = 38, padR = 16, padT = 16, padB = 28;
    var plotW = W - padL - padR, plotH = H - padT - padB;
    var svg = svgEl('svg', { viewBox: '0 0 ' + W + ' ' + H, width: '100%', role: 'img', 'aria-label': 'Dual innings Run Worm chart' });

    for (var g = 0; g <= 4; g++) {
      var gy = padT + (plotH * g) / 4;
      svg.appendChild(svgEl('line', { x1: padL, y1: gy, x2: W - padR, y2: gy, stroke: 'rgba(148,163,184,0.35)', 'stroke-dasharray': '3,3' }));
      var lbl = svgEl('text', { x: padL - 6, y: gy + 4, 'text-anchor': 'end', 'font-size': 10, fill: '#64748b' });
      lbl.textContent = String(Math.round(maxRuns * (1 - g / 4)));
      svg.appendChild(lbl);
    }

    series.forEach(function (s) {
      var pts = s.overs || [];
      if (pts.length === 0) return;
      var color = String(s.color || '#0ea5e9');
      var d = 'M ' + padL + ' ' + (padT + plotH);
      pts.forEach(function (pt) {
        var x = padL + (pt.over / maxOver) * plotW;
        var y = padT + plotH - (pt.runs / maxRuns) * plotH;
        d += ' L ' + x.toFixed(1) + ' ' + y.toFixed(1);
      });
      svg.appendChild(svgEl('path', { d: d, fill: 'none', stroke: color, 'stroke-width': 2.8, 'stroke-linecap': 'round', 'stroke-linejoin': 'round' }));
      pts.forEach(function (pt) {
        if ((pt.wickets || 0) > 0) {
          var cx = padL + (pt.over / maxOver) * plotW;
          var cy = padT + plotH - (pt.runs / maxRuns) * plotH;
          svg.appendChild(svgEl('circle', { cx: cx.toFixed(1), cy: cy.toFixed(1), r: 4.5, fill: '#ef4444', stroke: '#ffffff', 'stroke-width': 1.5 }));
        }
      });
    });

    var legend = document.createElement('div');
    legend.className = 'd-flex flex-wrap gap-3 small mt-2 justify-content-center';
    series.forEach(function (s) {
      var item = document.createElement('span');
      item.className = 'd-inline-flex align-items-center gap-1 fw-semibold';
      var dot = document.createElement('span');
      dot.style.cssText = 'width:10px;height:10px;border-radius:50%;display:inline-block;background:' + String(s.color || '#0ea5e9');
      item.appendChild(dot);
      item.appendChild(document.createTextNode(String(s.label || 'Team')));
      legend.appendChild(item);
    });
    var wDot = document.createElement('span');
    wDot.className = 'd-inline-flex align-items-center gap-1 text-muted';
    var rd = document.createElement('span');
    rd.style.cssText = 'width:8px;height:8px;border-radius:50%;display:inline-block;background:#ef4444';
    wDot.appendChild(rd);
    wDot.appendChild(document.createTextNode('Wicket'));
    legend.appendChild(wDot);

    container.appendChild(svg);
    container.appendChild(legend);
  }

  function renderPartnershipBars(container, pairs) {
    if (!container) return;
    clearEl(container);
    if (!Array.isArray(pairs) || pairs.length === 0) return;
    var maxRuns = 10;
    pairs.forEach(function (p) { if (p.runs > maxRuns) maxRuns = p.runs; });
    pairs.forEach(function (p) {
      var wrap = document.createElement('div');
      wrap.className = 'mb-2';
      var head = document.createElement('div');
      head.className = 'd-flex justify-content-between small mb-1';
      var l = document.createElement('span'); l.className = 'fw-semibold'; l.textContent = String(p.label);
      var r = document.createElement('span'); r.className = 'text-muted'; r.textContent = p.runs + ' (' + p.balls + ')';
      head.appendChild(l); head.appendChild(r);
      var bar = document.createElement('div');
      bar.style.cssText = 'height:8px;border-radius:99px;background:rgba(148,163,184,0.22);overflow:hidden;';
      var fill = document.createElement('div');
      var pct = Math.max(4, Math.round((p.runs / maxRuns) * 100));
      fill.style.cssText = 'height:100%;width:' + pct + '%;border-radius:99px;background:linear-gradient(90deg,#10b981,#f97316);';
      bar.appendChild(fill);
      wrap.appendChild(head); wrap.appendChild(bar);
      container.appendChild(wrap);
    });
  }

  function initFanPolls() {
    document.querySelectorAll('[data-hk-poll]').forEach(function (card) {
      var uuid = card.getAttribute('data-hk-poll') || '';
      var msgEl = card.querySelector('[data-poll-msg]');
      card.querySelectorAll('[data-poll-vote]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var choice = btn.getAttribute('data-poll-vote') || '';
          btn.disabled = true;
          fetch('/polls/' + encodeURIComponent(uuid) + '/vote', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
              'Content-Type': 'application/x-www-form-urlencoded',
              'Accept': 'application/json',
              'X-CSRF-Token': readCsrf()
            },
            body: 'choice=' + encodeURIComponent(choice) + '&_csrf_token=' + encodeURIComponent(readCsrf())
          })
            .then(function (r) { return r.json(); })
            .then(function (json) {
              if (msgEl) msgEl.textContent = json.message || 'Done!';
              var pollObj = (json.data && json.data.poll) ? json.data.poll : json.poll;
              if (pollObj) {
                var a = Number(pollObj.votes_a || 0);
                var b = Number(pollObj.votes_b || 0);
                var c = Number(pollObj.votes_c || 0);
                var tot = Math.max(1, a + b + c);
                [['a', a], ['b', b], ['c', c]].forEach(function (pair) {
                  var pct = Math.round((pair[1] / tot) * 100);
                  var bar = card.querySelector('[data-poll-bar="' + pair[0] + '"]');
                  var pctLbl = card.querySelector('[data-poll-pct="' + pair[0] + '"]');
                  if (bar) bar.style.width = pct + '%';
                  if (pctLbl) pctLbl.textContent = pct + '% (' + pair[1] + ')';
                });
                var totEl = card.querySelector('[data-poll-total]');
                if (totEl) totEl.textContent = (a + b + c) + ' votes';
              }
            })
            .catch(function () {
              if (msgEl) msgEl.textContent = 'Could not submit vote. Please retry.';
            })
            .finally(function () {
              btn.disabled = false;
            });
        });
      });
    });
  }

  function initSponsorBeacons() {
    document.querySelectorAll('[data-sponsor-track]').forEach(function (el) {
      var uuid = el.getAttribute('data-sponsor-track') || '';
      if (!uuid) return;
      fetch('/api/v1/public/sponsors/' + encodeURIComponent(uuid) + '/event', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ event: 'impression' })
      }).catch(function () {});
      el.addEventListener('click', function () {
        fetch('/api/v1/public/sponsors/' + encodeURIComponent(uuid) + '/event', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ event: 'click' })
        }).catch(function () {});
      });
    });
  }

  function initWormContainers() {
    document.querySelectorAll('[data-hk-worm]').forEach(function (el) {
      try {
        var data = JSON.parse(el.getAttribute('data-hk-worm') || '[]');
        renderWormChart(el, data);
      } catch (e) {}
    });
  }

  function initWhatsAppButtons() {
    document.querySelectorAll('[data-wa-copy-text]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var text = btn.getAttribute('data-wa-copy-text') || '';
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(text).then(function () {
            var old = btn.textContent;
            btn.textContent = 'Copied!';
            setTimeout(function () { btn.textContent = old; }, 1600);
          }).catch(function () {});
        }
      });
    });
  }

  window.HKPhase15 = {
    applyTheme: applyTheme,
    playSound: playSound,
    renderWormChart: renderWormChart,
    renderPartnershipBars: renderPartnershipBars,
    buildWhatsAppUrl: function (text) {
      return 'https://wa.me/?text=' + encodeURIComponent(String(text || ''));
    }
  };

  document.addEventListener('DOMContentLoaded', function () {
    initThemeSwitcher();
    initFanPolls();
    initSponsorBeacons();
    initWormContainers();
    initWhatsAppButtons();
  });
})();
