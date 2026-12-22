/**
 * HK Cricket Live — Realistic Broadcast Hawk-Eye, Stadium 3D & Wagon Wheel Engine
 * Pure Vanilla JS + HTML5 Canvas layered over real photorealistic floodlit stadium photography.
 * Zero external dependencies, zero innerHTML/outerHTML/eval/alert.
 *
 * View Modes:
 * - "stadium" (default): Real aerial floodlit stadium + luminous 3D parabolic ball tracking ribbons
 * - "hawkeye": Real bowler-end 22-yard pitch POV + line/length pitch map + stump projection
 * - "wagon":   True 360° broadcast wagon wheel with fielding zones & shot rays
 */
(function () {
  'use strict';

  var prefersReducedMotion = false;
  try {
    prefersReducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  } catch (e) {}

  // Preload photorealistic stadium assets once
  var imgStadium = new Image();
  imgStadium.src = '/assets/images/stadium-hero.jpg';
  var imgPitch = new Image();
  imgPitch.src = '/assets/images/pitch-pov.jpg';

  function clamp(v, lo, hi) { return Math.max(lo, Math.min(hi, v)); }

  function drawCoverImage(ctx, img, w, h, panX, panY, zoom) {
    if (!img || !img.complete || !img.naturalWidth) {
      var bg = ctx.createLinearGradient(0, 0, 0, h);
      bg.addColorStop(0, '#040c18');
      bg.addColorStop(1, '#0b1d36');
      ctx.fillStyle = bg;
      ctx.fillRect(0, 0, w, h);
      return null;
    }
    var z = zoom || 1.04;
    var ir = img.naturalWidth / img.naturalHeight;
    var cr = w / h;
    var dw, dh;
    if (cr > ir) {
      dw = w * z;
      dh = dw / ir;
    } else {
      dh = h * z;
      dw = dh * ir;
    }
    var dx = (w - dw) * 0.5 + panX;
    var dy = (h - dh) * 0.5 + panY;
    ctx.drawImage(img, dx, dy, dw, dh);
    return { dx: dx, dy: dy, dw: dw, dh: dh };
  }

  function ArenaInstance(root) {
    this.root = root;
    this.canvas = root.querySelector('.hk-stadium-canvas');
    if (!this.canvas) return;
    this.ctx = this.canvas.getContext('2d');
    if (!this.ctx) return;

    this.calloutEl = root.querySelector('.hk-stadium-callout');
    this.telemetrySpeed = root.querySelector('[data-tel-speed]');
    this.telemetryDist = root.querySelector('[data-tel-dist]');
    this.telemetryLabel = root.querySelector('[data-tel-label]');

    var initMode = root.getAttribute('data-camera') || 'stadium';
    if (initMode === 'orbit' || initMode === 'broadcast') initMode = 'stadium';
    if (initMode === 'bowler') initMode = 'hawkeye';
    if (initMode === 'top') initMode = 'wagon';
    this.mode = initMode;

    this.panX = 0;
    this.panY = 0;
    this.targetPanX = 0;
    this.targetPanY = 0;
    this.zoom = 1.05;
    this.targetZoom = 1.05;
    this.dragging = false;
    this.lastX = 0;
    this.lastY = 0;

    this.tick = 0;
    this.running = true;
    this.activeShot = null;
    this.history = [
      // Subtle realistic starter shots so the arena looks immediately alive
      { kind: 'four', angle: -0.68, distNorm: 0.96, peak: 0.24, pitchX: 0.22, pitchY: 0.36, speed: 136.4, meters: 72 },
      { kind: 'six',  angle: 0.48,  distNorm: 1.18, peak: 0.72, pitchX: -0.12, pitchY: 0.42, speed: 139.2, meters: 94 },
      { kind: '1',    angle: -1.65, distNorm: 0.48, peak: 0.16, pitchX: 0.08, pitchY: 0.56, speed: 141.8, meters: 34 },
      { kind: '2',    angle: 1.42,  distNorm: 0.68, peak: 0.20, pitchX: -0.18, pitchY: 0.48, speed: 133.5, meters: 51 }
    ];
    this.impactFlash = 0;
    this.impactColor = '#10b981';
    this.calloutTimer = null;

    this.bindEvents();
    this.resize();
    this.loop();

    if (root.getAttribute('data-auto-demo') === 'true' && !prefersReducedMotion) {
      this.startDemoLoop();
    }
  }

  ArenaInstance.prototype.resize = function () {
    var dpr = Math.min(window.devicePixelRatio || 1, 2);
    var rect = this.canvas.getBoundingClientRect();
    var w = Math.max(280, Math.floor(rect.width || 640));
    var h = Math.max(200, Math.floor(rect.height || 380));
    this.w = w;
    this.h = h;
    this.canvas.width = Math.floor(w * dpr);
    this.canvas.height = Math.floor(h * dpr);
    this.ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  };

  ArenaInstance.prototype.bindEvents = function () {
    var self = this;
    window.addEventListener('resize', function () { self.resize(); });

    this.canvas.addEventListener('pointerdown', function (e) {
      self.dragging = true;
      self.lastX = e.clientX;
      self.lastY = e.clientY;
    });
    this.canvas.addEventListener('pointermove', function (e) {
      if (!self.dragging) return;
      var dx = e.clientX - self.lastX;
      var dy = e.clientY - self.lastY;
      self.lastX = e.clientX;
      self.lastY = e.clientY;
      self.targetPanX = clamp(self.targetPanX + dx * 0.45, -36, 36);
      self.targetPanY = clamp(self.targetPanY + dy * 0.35, -24, 24);
    });
    function stopDrag() { self.dragging = false; }
    this.canvas.addEventListener('pointerup', stopDrag);
    this.canvas.addEventListener('pointercancel', stopDrag);

    this.canvas.addEventListener('wheel', function (e) {
      e.preventDefault();
      self.targetZoom = clamp(self.targetZoom + (e.deltaY > 0 ? -0.04 : 0.04), 1.0, 1.24);
    }, { passive: false });

    this.root.querySelectorAll('[data-cam-preset]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var preset = btn.getAttribute('data-cam-preset');
        self.setCamera(preset);
        self.root.querySelectorAll('[data-cam-preset]').forEach(function (b) {
          b.classList.toggle('is-active', b === btn);
        });
      });
    });

    this.root.querySelectorAll('[data-sim-shot]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        self.trigger(btn.getAttribute('data-sim-shot'));
      });
    });
  };

  ArenaInstance.prototype.setCamera = function (preset) {
    if (preset === 'orbit' || preset === 'broadcast' || preset === 'stadium') this.mode = 'stadium';
    else if (preset === 'bowler' || preset === 'hawkeye') this.mode = 'hawkeye';
    else if (preset === 'top' || preset === 'wagon') this.mode = 'wagon';
    this.targetPanX = 0;
    this.targetPanY = 0;
    this.targetZoom = 1.05;
  };

  ArenaInstance.prototype.startDemoLoop = function () {
    var self = this;
    var seq = ['four', 'dot', 'six', '1', 'wicket'];
    var idx = 0;
    window.setInterval(function () {
      if (document.hidden || self.activeShot) return;
      self.trigger(seq[idx % seq.length], { silent: idx % 2 === 1 });
      idx++;
    }, 4200);
  };

  ArenaInstance.prototype.showCallout = function (text, cls) {
    if (!this.calloutEl || !text) return;
    this.calloutEl.className = 'hk-stadium-callout ' + cls + ' show';
    this.calloutEl.textContent = text;
    if (this.calloutTimer) window.clearTimeout(this.calloutTimer);
    var el = this.calloutEl;
    this.calloutTimer = window.setTimeout(function () {
      el.classList.remove('show');
    }, 2200);
  };

  ArenaInstance.prototype.updateTelemetry = function (speed, dist, label) {
    if (this.telemetrySpeed) this.telemetrySpeed.textContent = speed.toFixed(1) + ' km/h';
    if (this.telemetryDist) this.telemetryDist.textContent = dist > 0 ? dist + 'm' : '—';
    if (this.telemetryLabel) this.telemetryLabel.textContent = label;
  };

  ArenaInstance.prototype.trigger = function (kind, opts) {
    opts = opts || {};
    var k = String(kind || 'dot').toLowerCase();
    var speed = 132 + Math.random() * 14;
    var angle = (Math.random() - 0.5) * Math.PI * 1.85;
    var distNorm = 0.5;
    var peak = 0.2;
    var meters = 0;
    var color = '#e2e8f0';
    var pitchX = (Math.random() - 0.5) * 0.42;
    var pitchY = 0.32 + Math.random() * 0.34;
    var callout = '';
    var cls = 'hk-callout-run';
    var telLabel = 'GOOD LENGTH';

    if (k === 'six') {
      color = '#fbbf24';
      distNorm = 1.16 + Math.random() * 0.14;
      peak = 0.72 + Math.random() * 0.16;
      meters = 82 + Math.floor(Math.random() * 24);
      pitchY = 0.24 + Math.random() * 0.16;
      callout = opts.label || ('SIX · ' + meters + 'm');
      cls = 'hk-callout-six';
      telLabel = 'MAXIMUM • ' + (27 + Math.floor(Math.random() * 9)) + '°';
    } else if (k === 'four') {
      color = '#34d399';
      distNorm = 0.96 + Math.random() * 0.05;
      peak = 0.22 + Math.random() * 0.1;
      meters = 64 + Math.floor(Math.random() * 12);
      pitchY = 0.28 + Math.random() * 0.18;
      callout = opts.label || ('FOUR · ' + meters + 'm');
      cls = 'hk-callout-four';
      telLabel = 'BOUNDARY • RACER';
    } else if (k === 'wicket') {
      color = '#f87171';
      distNorm = 0.04;
      peak = 0.05;
      meters = 0;
      pitchX = (Math.random() - 0.5) * 0.12;
      pitchY = 0.14 + Math.random() * 0.16;
      speed = 138 + Math.random() * 9;
      callout = opts.label || 'WICKET · THREE REDS';
      cls = 'hk-callout-wicket';
      telLabel = 'HITTING STUMPS';
    } else if (k === 'extra' || k === 'wide' || k === 'nb') {
      color = '#fde047';
      distNorm = 0.12;
      peak = 0.06;
      pitchX = (Math.random() > 0.5 ? 1 : -1) * 0.65;
      pitchY = 0.22;
      callout = opts.label || (k === 'nb' ? 'NO BALL • FREE HIT' : 'WIDE BALL');
      cls = 'hk-callout-six';
      telLabel = 'EXTRA DELIVERY';
    } else if (k === '1' || k === '2' || k === '3' || k === 'run') {
      color = '#38bdf8';
      distNorm = k === '2' || k === '3' ? 0.68 : 0.44;
      peak = 0.18;
      meters = k === '2' ? 46 : (k === '3' ? 58 : 28);
      telLabel = 'ROTATING STRIKE';
      callout = opts.label || (k === 'run' ? 'RUNS' : ('+' + k + ' RUN'));
    } else {
      color = '#cbd5e1';
      distNorm = 0.16;
      peak = 0.09;
      telLabel = 'DOT BALL';
    }

    var shot = {
      kind: k,
      t: 0,
      dur: k === 'six' ? 84 : (k === 'four' ? 68 : 54),
      angle: angle,
      distNorm: distNorm,
      peak: peak,
      color: color,
      pitchX: pitchX,
      pitchY: pitchY,
      speed: speed,
      meters: meters
    };
    this.activeShot = shot;
    this.impactColor = color;
    this.impactFlash = 1.0;

    if (k !== 'dot') {
      this.history.push(shot);
      if (this.history.length > 14) this.history.shift();
    } else {
      this.history.push(shot);
      if (this.history.length > 14) this.history.shift();
    }

    this.updateTelemetry(speed, meters, telLabel);
    if (callout && !opts.silent) {
      this.showCallout(callout, cls);
    }
  };

  ArenaInstance.prototype.shotColor = function (kind) {
    if (kind === 'six') return '#fbbf24';
    if (kind === 'four') return '#34d399';
    if (kind === 'wicket') return '#ef4444';
    if (kind === '1' || kind === '2' || kind === '3' || kind === 'run') return '#38bdf8';
    if (kind === 'extra' || kind === 'wide' || kind === 'nb') return '#fde047';
    return '#cbd5e1';
  };

  ArenaInstance.prototype.renderStadium = function () {
    var ctx = this.ctx, w = this.w, h = this.h;
    var drift = prefersReducedMotion ? 0 : Math.sin(this.tick * 0.008) * 10;
    drawCoverImage(ctx, imgStadium, w, h, this.panX + drift, this.panY, this.zoom);

    // Subtle cinematic edge vignette (keeps bright green stadium center crisp)
    var vig = ctx.createRadialGradient(w * 0.5, h * 0.55, w * 0.22, w * 0.5, h * 0.5, w * 0.72);
    vig.addColorStop(0, 'rgba(0,0,0,0)');
    vig.addColorStop(1, 'rgba(2,8,23,0.62)');
    ctx.fillStyle = vig;
    ctx.fillRect(0, 0, w, h);

    // Center pitch anchor inside the real stadium photo
    var cx = w * 0.5 + this.panX * 0.7 + drift * 0.7;
    var cy = h * 0.56 + this.panY * 0.7;
    var rx = w * 0.34 * this.zoom;
    var ry = h * 0.26 * this.zoom;

    // Historical subtle Hawk-Eye ribbons
    for (var i = 0; i < this.history.length; i++) {
      var s = this.history[i];
      if (s.kind === 'dot' || s.kind === 'wicket') continue;
      var ex = cx + Math.sin(s.angle) * rx * s.distNorm;
      var ey = cy + Math.cos(s.angle) * ry * s.distNorm * 0.92;
      var cpx = (cx + ex) * 0.5;
      var cpy = Math.min(cy, ey) - h * s.peak * 0.48;

      ctx.save();
      ctx.beginPath();
      ctx.moveTo(cx, cy);
      ctx.quadraticCurveTo(cpx, cpy, ex, ey);
      ctx.strokeStyle = this.shotColor(s.kind);
      ctx.globalAlpha = s === this.activeShot ? 0.15 : 0.28;
      ctx.lineWidth = s.kind === 'six' ? 2.2 : 1.5;
      ctx.stroke();
      ctx.fillStyle = this.shotColor(s.kind);
      ctx.globalAlpha = 0.65;
      ctx.beginPath();
      ctx.arc(ex, ey, s.kind === 'six' ? 3.5 : 2.5, 0, Math.PI * 2);
      ctx.fill();
      ctx.restore();
    }

    // Active animated luminous 3D ball trajectory
    var a = this.activeShot;
    if (a) {
      a.t++;
      var u = a.t / a.dur;
      if (u >= 1) {
        this.activeShot = null;
      } else {
        var tex = cx + Math.sin(a.angle) * rx * a.distNorm;
        var tey = cy + Math.cos(a.angle) * ry * a.distNorm * 0.92;
        var mpx = (cx + tex) * 0.5;
        var mpy = Math.min(cy, tey) - h * a.peak * 0.52;

        // Pulsing turf ring at striker crease
        ctx.save();
        ctx.strokeStyle = a.color;
        ctx.globalAlpha = Math.max(0, 1 - u * 1.4);
        ctx.lineWidth = 2.5;
        ctx.beginPath();
        ctx.ellipse(cx, cy, 10 + u * 54, 4 + u * 22, 0, 0, Math.PI * 2);
        ctx.stroke();
        ctx.restore();

        // Draw smooth trail up to t = u
        ctx.save();
        ctx.beginPath();
        var steps = 36;
        var bx = cx, by = cy;
        for (var j = 0; j <= steps; j++) {
          var p = (j / steps) * u;
          var inv = 1 - p;
          var px = inv * inv * cx + 2 * inv * p * mpx + p * p * tex;
          var py = inv * inv * cy + 2 * inv * p * mpy + p * p * tey;
          if (j === 0) ctx.moveTo(px, py);
          else ctx.lineTo(px, py);
          bx = px;
          by = py;
        }
        ctx.strokeStyle = a.color;
        ctx.lineWidth = a.kind === 'six' ? 4.5 : 3.2;
        ctx.lineCap = 'round';
        ctx.shadowColor = a.color;
        ctx.shadowBlur = 16;
        ctx.stroke();

        // Crisp glowing ball head
        ctx.shadowBlur = 18;
        ctx.fillStyle = '#ffffff';
        ctx.beginPath();
        ctx.arc(bx, by, a.kind === 'six' ? 5.2 : 4.2, 0, Math.PI * 2);
        ctx.fill();
        ctx.restore();
      }
    }

    // Impact glow ring around center
    if (this.impactFlash > 0.02) {
      ctx.save();
      ctx.strokeStyle = this.impactColor;
      ctx.globalAlpha = this.impactFlash * 0.45;
      ctx.lineWidth = 3;
      ctx.beginPath();
      ctx.ellipse(cx, cy, rx * 0.94, ry * 0.94, 0, 0, Math.PI * 2);
      ctx.stroke();
      ctx.restore();
    }
  };

  ArenaInstance.prototype.renderHawkeye = function () {
    var ctx = this.ctx, w = this.w, h = this.h;
    drawCoverImage(ctx, imgPitch, w, h, this.panX * 0.5, this.panY * 0.3, this.zoom);

    var dim = ctx.createLinearGradient(0, 0, 0, h);
    dim.addColorStop(0, 'rgba(4,12,26,0.35)');
    dim.addColorStop(1, 'rgba(4,12,26,0.22)');
    ctx.fillStyle = dim;
    ctx.fillRect(0, 0, w, h);

    // Perspective trapezoid matching real clay pitch
    var topY = h * 0.535;
    var botY = h * 0.98;
    var topHalf = w * 0.048;
    var botHalf = w * 0.25;
    var cx = w * 0.5;

    function pitchPt(nx, ny) {
      // nx: -1..1 (off..leg), ny: 0 (stumps)..1 (bowler end)
      var y = topY + (botY - topY) * ny;
      var hw = topHalf + (botHalf - topHalf) * ny;
      return { x: cx + nx * hw, y: y, hw: hw };
    }

    // Subtle length zone guide lines (Yorker, Full, Good, Short)
    var zones = [
      { y: 0.14, label: 'YORKER', c: 'rgba(239,68,68,0.45)' },
      { y: 0.30, label: 'FULL', c: 'rgba(16,185,129,0.45)' },
      { y: 0.50, label: 'GOOD', c: 'rgba(245,158,11,0.42)' },
      { y: 0.72, label: 'SHORT', c: 'rgba(56,189,248,0.42)' }
    ];
    ctx.save();
    ctx.font = '700 10px system-ui, sans-serif';
    for (var z = 0; z < zones.length; z++) {
      var l = pitchPt(-1.05, zones[z].y);
      var r = pitchPt(1.05, zones[z].y);
      ctx.beginPath();
      ctx.moveTo(l.x, l.y);
      ctx.lineTo(r.x, r.y);
      ctx.strokeStyle = zones[z].c;
      ctx.lineWidth = 1.5;
      ctx.setLineDash([5, 5]);
      ctx.stroke();
      ctx.setLineDash([]);
      ctx.fillStyle = 'rgba(255,255,255,0.88)';
      ctx.fillText(zones[z].label, r.x + 8, r.y + 3);
    }
    ctx.restore();

    // Persistent pitch bounce dots
    for (var i = 0; i < this.history.length; i++) {
      var s = this.history[i];
      var pt = pitchPt(s.pitchX, s.pitchY);
      var col = this.shotColor(s.kind);
      ctx.save();
      ctx.fillStyle = col;
      ctx.globalAlpha = 0.88;
      ctx.beginPath();
      ctx.ellipse(pt.x, pt.y, 4.5 + s.pitchY * 5, 2.5 + s.pitchY * 2.8, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.strokeStyle = 'rgba(255,255,255,0.8)';
      ctx.lineWidth = 1;
      ctx.stroke();
      ctx.restore();
    }

    // Active animated ball tracking down the pitch into the stumps
    var a = this.activeShot || this.history[this.history.length - 1];
    if (a) {
      var prog = 1;
      if (this.activeShot) {
        a.t++;
        prog = clamp(a.t / 46, 0, 1);
        if (a.t >= 60) this.activeShot = null;
      }
      var start = { x: cx + a.pitchX * botHalf * 1.15, y: botY - 40 };
      var bounce = pitchPt(a.pitchX, a.pitchY);
      var end = { x: cx + (a.kind === 'wicket' ? 0 : a.pitchX * 14), y: topY - (a.kind === 'wicket' ? 14 : 26) };
      var col2 = this.shotColor(a.kind);

      ctx.save();
      ctx.strokeStyle = col2;
      ctx.lineWidth = 3.5;
      ctx.shadowColor = col2;
      ctx.shadowBlur = 14;
      ctx.beginPath();
      ctx.moveTo(start.x, start.y);
      if (prog < 0.55) {
        var f = prog / 0.55;
        ctx.lineTo(start.x + (bounce.x - start.x) * f, start.y + (bounce.y - start.y) * f);
      } else {
        ctx.lineTo(bounce.x, bounce.y);
        var f2 = (prog - 0.55) / 0.45;
        ctx.lineTo(bounce.x + (end.x - bounce.x) * f2, bounce.y + (end.y - bounce.y) * f2);
      }
      ctx.stroke();

      // Ball sphere
      var bx = prog < 0.55
        ? start.x + (bounce.x - start.x) * (prog / 0.55)
        : bounce.x + (end.x - bounce.x) * ((prog - 0.55) / 0.45);
      var by = prog < 0.55
        ? start.y + (bounce.y - start.y) * (prog / 0.55)
        : bounce.y + (end.y - bounce.y) * ((prog - 0.55) / 0.45);
      ctx.fillStyle = '#ef4444';
      ctx.beginPath();
      ctx.arc(bx, by, 6.2 - prog * 2, 0, Math.PI * 2);
      ctx.fill();
      ctx.strokeStyle = '#ffffff';
      ctx.lineWidth = 1.4;
      ctx.stroke();
      ctx.restore();
    }
  };

  ArenaInstance.prototype.renderWagon = function () {
    var ctx = this.ctx, w = this.w, h = this.h;
    var bg = ctx.createRadialGradient(w * 0.5, h * 0.5, 20, w * 0.5, h * 0.5, Math.max(w, h) * 0.7);
    bg.addColorStop(0, '#0f3b26');
    bg.addColorStop(0.55, '#072217');
    bg.addColorStop(1, '#040c18');
    ctx.fillStyle = bg;
    ctx.fillRect(0, 0, w, h);

    var cx = w * 0.5, cy = h * 0.52;
    var R = Math.min(w, h) * 0.4;

    // Alternating lush mowed grass circles
    ctx.fillStyle = '#0f4c2f';
    ctx.beginPath(); ctx.arc(cx, cy, R, 0, Math.PI * 2); ctx.fill();
    ctx.fillStyle = '#14623c';
    ctx.beginPath(); ctx.arc(cx, cy, R * 0.76, 0, Math.PI * 2); ctx.fill();
    ctx.fillStyle = '#177547';
    ctx.beginPath(); ctx.arc(cx, cy, R * 0.48, 0, Math.PI * 2); ctx.fill();

    // Boundary rope & 30-yard circle
    ctx.strokeStyle = 'rgba(255,255,255,0.82)';
    ctx.lineWidth = 2;
    ctx.beginPath(); ctx.arc(cx, cy, R, 0, Math.PI * 2); ctx.stroke();

    ctx.save();
    ctx.setLineDash([5, 5]);
    ctx.strokeStyle = 'rgba(255,255,255,0.55)';
    ctx.lineWidth = 1.3;
    ctx.beginPath(); ctx.arc(cx, cy, R * 0.46, 0, Math.PI * 2); ctx.stroke();
    ctx.restore();

    // 8 Fielding Zone Labels
    var labels = [
      { a: 0, t: 'STRAIGHT' }, { a: 0.78, t: 'LONG-OFF' }, { a: 1.57, t: 'COVER' },
      { a: 2.35, t: 'THIRD MAN' }, { a: 3.14, t: 'FINE LEG' }, { a: -2.35, t: 'SQ. LEG' },
      { a: -1.57, t: 'MID-WICKET' }, { a: -0.78, t: 'LONG-ON' }
    ];
    ctx.fillStyle = 'rgba(226,232,240,0.72)';
    ctx.font = '700 10px system-ui, sans-serif';
    ctx.textAlign = 'center';
    for (var l = 0; l < labels.length; l++) {
      var lx = cx + Math.sin(labels[l].a) * (R + 20);
      var ly = cy - Math.cos(labels[l].a) * (R + 15);
      ctx.fillText(labels[l].t, lx, ly);
    }

    // Center pitch strip
    ctx.fillStyle = '#d6c39c';
    ctx.fillRect(cx - 5, cy - 18, 10, 36);

    // Shot rays
    for (var i = 0; i < this.history.length; i++) {
      var s = this.history[i];
      if (s.kind === 'dot' || s.kind === 'wicket') continue;
      var ex = cx + Math.sin(s.angle) * R * clamp(s.distNorm, 0.25, 1.03);
      var ey = cy - Math.cos(s.angle) * R * clamp(s.distNorm, 0.25, 1.03);
      var col = this.shotColor(s.kind);
      ctx.save();
      ctx.strokeStyle = col;
      ctx.lineWidth = s.kind === 'six' ? 3 : (s.kind === 'four' ? 2.4 : 1.7);
      ctx.globalAlpha = 0.85;
      ctx.shadowColor = col;
      ctx.shadowBlur = s.kind === 'six' ? 10 : 5;
      ctx.beginPath();
      ctx.moveTo(cx, cy - 6);
      ctx.lineTo(ex, ey);
      ctx.stroke();
      ctx.fillStyle = col;
      ctx.beginPath();
      ctx.arc(ex, ey, s.kind === 'six' ? 4.5 : 3.2, 0, Math.PI * 2);
      ctx.fill();
      ctx.restore();
    }

    if (this.activeShot) {
      this.activeShot.t++;
      if (this.activeShot.t >= this.activeShot.dur) this.activeShot = null;
    }
  };

  ArenaInstance.prototype.loop = function () {
    var self = this;
    function frame() {
      if (!self.running) return;
      self.tick++;
      self.panX += (self.targetPanX - self.panX) * 0.08;
      self.panY += (self.targetPanY - self.panY) * 0.08;
      self.zoom += (self.targetZoom - self.zoom) * 0.08;
      if (self.impactFlash > 0) self.impactFlash = Math.max(0, self.impactFlash - 0.015);

      if (self.mode === 'hawkeye') self.renderHawkeye();
      else if (self.mode === 'wagon') self.renderWagon();
      else self.renderStadium();

      window.requestAnimationFrame(frame);
    }
    window.requestAnimationFrame(frame);
  };

  var instances = [];
  window.HKStadium3D = {
    trigger: function (kind, opts) {
      instances.forEach(function (inst) { inst.trigger(kind, opts); });
    },
    setCamera: function (preset) {
      instances.forEach(function (inst) { inst.setCamera(preset); });
    }
  };

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-hk-stadium-3d]').forEach(function (el) {
      instances.push(new ArenaInstance(el));
    });
  });
})();
