/**
 * HK Cricket Live — Phase 16 IPL Pro Analytics Renderer
 * Strictly DOM-safe: ZERO innerHTML, outerHTML, document.write, eval, alert, or open.
 * Renders real DB-backed Wagon Wheel, Pitch Map, Manhattan, Partnerships, FOW,
 * Win Probability Curve, Powerplay/DRS/Timeout/Sub badges & TV Alert Banner.
 */
(function () {
  'use strict';

  function clear(el) { while (el && el.firstChild) el.removeChild(el.firstChild); }

  function svgEl(tag, attrs) {
    var el = document.createElementNS('http://www.w3.org/2000/svg', tag);
    if (attrs) {
      Object.keys(attrs).forEach(function (k) { el.setAttribute(k, String(attrs[k])); });
    }
    return el;
  }

  function renderWagonWheel(container, points) {
    if (!container) return;
    clear(container);
    if (!points || points.length === 0) {
      var m = document.createElement('div');
      m.className = 'small text-muted py-3 text-center';
      m.textContent = 'Tag shots in the Live Scoring Panel to draw the real Wagon Wheel.';
      container.appendChild(m);
      return;
    }
    var svg = svgEl('svg', { viewBox: '-115 -115 230 230', width: '100%', style: 'max-height:260px', role: 'img', 'aria-label': 'Real Wagon Wheel 360 chart' });
    svg.appendChild(svgEl('circle', { cx: 0, cy: 0, r: 105, fill: '#0b3d2e', stroke: '#ffffff', 'stroke-width': 2 }));
    svg.appendChild(svgEl('circle', { cx: 0, cy: 0, r: 50, fill: 'none', stroke: 'rgba(255,255,255,0.45)', 'stroke-dasharray': '4,4' }));
    svg.appendChild(svgEl('rect', { x: -4, y: -12, width: 8, height: 24, rx: 2, fill: '#e8d39a' }));
    points.forEach(function (pt) {
      var color = pt.isW ? '#ef4444' : (pt.is6 ? '#f97316' : (pt.is4 ? '#38bdf8' : '#fef08a'));
      var w = (pt.is6 || pt.is4 || pt.isW) ? 2.4 : 1.3;
      svg.appendChild(svgEl('line', { x1: 0, y1: 0, x2: pt.x, y2: pt.y, stroke: color, 'stroke-width': w, 'stroke-linecap': 'round', opacity: 0.9 }));
      svg.appendChild(svgEl('circle', { cx: pt.x, cy: pt.y, r: pt.is6 ? 4 : (pt.is4 || pt.isW ? 3.2 : 2.1), fill: color }));
    });
    container.appendChild(svg);
  }

  function renderPitchMap(container, points) {
    if (!container) return;
    clear(container);
    if (!points || points.length === 0) {
      var m = document.createElement('div');
      m.className = 'small text-muted py-3 text-center';
      m.textContent = 'Tag pitch bounce zones while scoring to draw the Hawk-Eye Pitch Map.';
      container.appendChild(m);
      return;
    }
    var svg = svgEl('svg', { viewBox: '-120 -8 240 120', width: '100%', style: 'max-height:230px', role: 'img', 'aria-label': 'Real Hawk-Eye Pitch Map' });
    svg.appendChild(svgEl('rect', { x: -105, y: 0, width: 210, height: 100, rx: 6, fill: '#d6be86', stroke: '#8c6d3f', 'stroke-width': 2 }));
    var zones = [[0, 18, 'YORKER', 'rgba(239,68,68,0.16)'], [18, 38, 'FULL', 'rgba(249,115,22,0.13)'], [38, 65, 'GOOD', 'rgba(16,185,129,0.13)'], [65, 100, 'SHORT', 'rgba(59,130,246,0.13)']];
    zones.forEach(function (z) {
      svg.appendChild(svgEl('rect', { x: -104, y: z[0], width: 208, height: z[1] - z[0], fill: z[3] }));
      var lbl = svgEl('text', { x: 100, y: (z[0] + z[1]) / 2 + 3, 'text-anchor': 'end', 'font-size': 7, 'font-weight': 700, fill: '#475569' });
      lbl.textContent = z[2];
      svg.appendChild(lbl);
    });
    svg.appendChild(svgEl('line', { x1: -104, y1: 12, x2: 104, y2: 12, stroke: '#ffffff', 'stroke-width': 1.5 }));
    points.forEach(function (pt) {
      var fill = pt.isW ? '#ef4444' : (pt.isB ? '#f97316' : '#0ea5e9');
      svg.appendChild(svgEl('circle', { cx: pt.x, cy: pt.y, r: pt.isW ? 4.5 : 3.5, fill: fill, stroke: '#ffffff', 'stroke-width': 1 }));
    });
    container.appendChild(svg);
  }

  function renderManhattan(container, manhattan) {
    if (!container) return;
    clear(container);
    var hasAny = false;
    var maxRuns = 10;
    var maxOv = 1;
    (manhattan || []).forEach(function (s) {
      (s.overs || []).forEach(function (o) {
        hasAny = true;
        if (o.runs > maxRuns) maxRuns = o.runs;
        if (o.over > maxOv) maxOv = o.over;
      });
    });
    if (!hasAny) {
      var m = document.createElement('div');
      m.className = 'small text-muted py-3 text-center';
      m.textContent = 'Manhattan over-by-over bars will populate once overs are bowled.';
      container.appendChild(m);
      return;
    }
    var W = 540, H = 190, padL = 30, padB = 24, padT = 14, padR = 10;
    var plotW = W - padL - padR, plotH = H - padT - padB;
    var slotW = plotW / maxOv;
    var svg = svgEl('svg', { viewBox: '0 0 ' + W + ' ' + H, width: '100%', role: 'img', 'aria-label': 'Manhattan over runs bar chart' });
    svg.appendChild(svgEl('line', { x1: padL, y1: padT + plotH, x2: W - padR, y2: padT + plotH, stroke: '#94a3b8' }));

    var numS = Math.max(1, manhattan.length);
    manhattan.forEach(function (s, si) {
      var barW = Math.max(4, (slotW - 4) / numS);
      (s.overs || []).forEach(function (o) {
        var x = padL + (o.over - 1) * slotW + 2 + si * barW;
        var h = Math.max(2, (o.runs / maxRuns) * plotH);
        var y = padT + plotH - h;
        svg.appendChild(svgEl('rect', { x: x.toFixed(1), y: y.toFixed(1), width: Math.max(2, barW - 1).toFixed(1), height: h.toFixed(1), rx: 2, fill: s.color || '#0ea5e9' }));
        if ((o.wickets || 0) > 0) {
          svg.appendChild(svgEl('circle', { cx: (x + barW / 2).toFixed(1), cy: Math.max(6, y - 5).toFixed(1), r: 3.5, fill: '#ef4444' }));
        }
      });
    });
    container.appendChild(svg);
  }

  function renderWinProb(container, curve) {
    if (!container) return;
    clear(container);
    if (!curve || curve.length < 2) {
      var m = document.createElement('div');
      m.className = 'small text-muted py-3 text-center';
      m.textContent = 'Live Win Probability curve activates during the 2nd innings chase.';
      container.appendChild(m);
      return;
    }
    var maxOv = Math.max(1, curve[curve.length - 1].over);
    var W = 540, H = 160, padL = 34, padR = 12, padT = 12, padB = 22;
    var plotW = W - padL - padR, plotH = H - padT - padB;
    var svg = svgEl('svg', { viewBox: '0 0 ' + W + ' ' + H, width: '100%', role: 'img', 'aria-label': 'Win probability curve' });
    svg.appendChild(svgEl('line', { x1: padL, y1: padT + plotH / 2, x2: W - padR, y2: padT + plotH / 2, stroke: 'rgba(148,163,184,0.5)', 'stroke-dasharray': '4,4' }));
    var d = '';
    curve.forEach(function (pt, idx) {
      var x = padL + (pt.over / maxOv) * plotW;
      var y = padT + plotH - (pt.win_prob_chase / 100) * plotH;
      d += (idx === 0 ? 'M ' : ' L ') + x.toFixed(1) + ' ' + y.toFixed(1);
    });
    svg.appendChild(svgEl('path', { d: d, fill: 'none', stroke: '#10b981', 'stroke-width': 3, 'stroke-linecap': 'round', 'stroke-linejoin': 'round' }));
    var l100 = svgEl('text', { x: padL - 5, y: padT + 8, 'text-anchor': 'end', 'font-size': 9, fill: '#64748b' }); l100.textContent = '100%';
    var l50 = svgEl('text', { x: padL - 5, y: padT + plotH / 2 + 3, 'text-anchor': 'end', 'font-size': 9, fill: '#64748b' }); l50.textContent = '50%';
    var l0 = svgEl('text', { x: padL - 5, y: padT + plotH, 'text-anchor': 'end', 'font-size': 9, fill: '#64748b' }); l0.textContent = '0%';
    svg.appendChild(l100); svg.appendChild(l50); svg.appendChild(l0);
    container.appendChild(svg);
  }

  function renderPills(container, items, classFn) {
    if (!container) return;
    clear(container);
    if (!items || items.length === 0) {
      var none = document.createElement('span');
      none.className = 'small text-muted';
      none.textContent = '—';
      container.appendChild(none);
      return;
    }
    items.forEach(function (it) {
      var sp = document.createElement('span');
      sp.className = classFn(it);
      sp.textContent = typeof it === 'string' ? it : String(it.label + ' (' + it.over + ')');
      container.appendChild(sp);
    });
  }

  function hydrateProMatch() {
    var root = document.getElementById('hkProAnalytics');
    if (!root) return;
    var uuid = root.getAttribute('data-match-uuid') || '';
    if (!uuid) return;

    function load() {
      fetch('/api/v1/public/match/' + encodeURIComponent(uuid) + '/pro', { cache: 'no-store' })
        .then(function (r) { return r.json(); })
        .then(function (json) {
          var d = (json && json.data) ? json.data : json;
          if (!d || d.error || (json && json.success === false)) return;
          var pp = document.getElementById('proPowerplay');
          if (pp && d.powerplay) pp.textContent = d.powerplay.label + ' · Max ' + d.powerplay.max_fielders_outside + ' outside';
          var drs = document.getElementById('proDrs');
          if (drs && d.drs) drs.textContent = d.drs.team_a_short + ': ' + d.drs.team_a_left + ' | ' + d.drs.team_b_short + ': ' + d.drs.team_b_left;
          var vAvg = document.getElementById('proVenueAvg');
          if (vAvg) vAvg.textContent = d.venue_avg_1st ? (d.venue_avg_1st + ' runs') : '—';
          var dls = document.getElementById('proDlsNote');
          if (dls) dls.textContent = (d.dls && d.dls.applied) ? ('DLS: ' + (d.dls.note || 'Applied')) : '';

          var pen = document.getElementById('proPenalty');
          if (pen && d.over_rate_penalty) {
            if (d.over_rate_penalty.team_a || d.over_rate_penalty.team_b) {
              pen.textContent = 'SLOW OVER-RATE PENALTY ACTIVE';
              pen.classList.remove('d-none');
            } else {
              pen.classList.add('d-none');
            }
          }

          renderWagonWheel(document.getElementById('proWagonWheel'), d.wagon_points);
          renderPitchMap(document.getElementById('proPitchMap'), d.pitch_points);
          renderManhattan(document.getElementById('proManhattan'), d.manhattan);
          renderWinProb(document.getElementById('proWinProb'), d.win_prob_curve);
          if (window.HKPhase15 && window.HKPhase15.renderPartnershipBars) {
            window.HKPhase15.renderPartnershipBars(document.getElementById('proPartnerships'), d.partnerships);
          }
          renderPills(document.getElementById('proFow'), d.fow, function () { return 'badge bg-danger-subtle text-danger me-1 mb-1'; });
          renderPills(document.getElementById('proFormA'), (d.form && d.form.team_a) || [], function (r) {
            return 'badge me-1 ' + (r === 'W' ? 'bg-success' : (r === 'L' ? 'bg-danger' : 'bg-secondary'));
          });
          renderPills(document.getElementById('proFormB'), (d.form && d.form.team_b) || [], function (r) {
            return 'badge me-1 ' + (r === 'W' ? 'bg-success' : (r === 'L' ? 'bg-danger' : 'bg-secondary'));
          });

          var subWrap = document.getElementById('proSubs');
          if (subWrap) {
            clear(subWrap);
            if (!d.substitutions || d.substitutions.length === 0) {
              var ns = document.createElement('span'); ns.className = 'small text-muted'; ns.textContent = 'No substitutions recorded yet.'; subWrap.appendChild(ns);
            } else {
              d.substitutions.forEach(function (s) {
                var bd = document.createElement('span');
                bd.className = 'badge bg-warning-subtle text-warning-emphasis me-2 mb-1';
                bd.textContent = s.team_short + ' (' + String(s.sub_type).replace('_', ' ') + '): ' + (s.player_out ? s.player_out + ' → ' : '') + s.player_in;
                subWrap.appendChild(bd);
              });
            }
          }

          // TV Alert Banner if present
          var tvBanner = document.getElementById('tvAlertBanner');
          if (tvBanner && d.broadcast_alert) {
            tvBanner.style.background = d.broadcast_alert.color || '#ea580c';
            tvBanner.textContent = d.broadcast_alert.title + ' — ' + d.broadcast_alert.subtitle;
            tvBanner.classList.remove('d-none');
          }
        })
        .catch(function () {});
    }

    load();
    setInterval(load, 8000);
  }

  document.addEventListener('DOMContentLoaded', hydrateProMatch);
})();
