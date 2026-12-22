/**
 * HK Cricket Live — Advanced Ground & Broadcast Helpers (DOM-Safe Vanilla JS)
 * Includes:
 * - Hindi / English Web Speech Voice Commentary Announcer
 * - Voice Scoring Microphone Command Parser (Four, Six, Wicket, Wide, Single, Dot)
 * - 1-Click Copy YouTube Chapters Formatter
 * Strictly ZERO innerHTML, outerHTML, document.write, eval, alert, or open.
 */
(function () {
  'use strict';

  var voiceEnabled = false;

  function speak(text) {
    if (!voiceEnabled || !('speechSynthesis' in window) || !text) return;
    try {
      window.speechSynthesis.cancel();
      var utter = new SpeechSynthesisUtterance(String(text));
      var isHi = window.HKI18n && window.HKI18n.get() === 'hi';
      utter.lang = isHi ? 'hi-IN' : 'en-IN';
      utter.rate = 1.04;
      window.speechSynthesis.speak(utter);
    } catch (e) {}
  }

  window.HKVoice = {
    isEnabled: function () { return voiceEnabled; },
    announceBall: function (lbl) {
      var isHi = window.HKI18n && window.HKI18n.get() === 'hi';
      var mapEn = {
        '0': 'Dot ball.',
        '1': 'Single taken.',
        '2': 'Two runs.',
        '4': 'What a shot! Four runs!',
        '6': 'Massive hit! Six runs!',
        'W': 'Wicket! Bowled out!',
        'WD': 'Wide ball.',
        'NB': 'No ball! Free hit next.'
      };
      var mapHi = {
        '0': 'डॉट बॉल।',
        '1': 'एक रन।',
        '2': 'दो रन।',
        '4': 'शानदार चौका!',
        '6': 'ज़बरदस्त छक्का!',
        'W': 'विकेट! आउट!',
        'WD': 'वाइड बॉल।',
        'NB': 'नो बॉल! फ्री हिट।'
      };
      var msg = (isHi ? mapHi : mapEn)[String(lbl)] || ('Ball ' + lbl);
      speak(msg);
    }
  };

  function initVoiceControls() {
    document.querySelectorAll('[data-voice-toggle]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        voiceEnabled = !voiceEnabled;
        btn.textContent = voiceEnabled ? 'Voice ON' : 'Voice OFF';
        btn.classList.toggle('btn-warning', voiceEnabled);
        btn.classList.toggle('btn-outline-light', !voiceEnabled);
        if (voiceEnabled) speak('Voice commentary enabled.');
      });
    });

    // Hook simulator delivery buttons for automatic voice commentary + toast undo hint
    document.querySelectorAll('[data-sim-shot]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var lbl = btn.getAttribute('data-sim-label') || btn.getAttribute('data-sim-shot') || '';
        window.HKVoice.announceBall(lbl.toUpperCase() === 'FOUR' ? '4' : (lbl.toUpperCase() === 'SIX' ? '6' : (lbl.toUpperCase() === 'WICKET' ? 'W' : lbl)));
      });
    });

    // Optional Speech-to-Score Mic button
    var micBtn = document.querySelector('[data-voice-mic]');
    if (micBtn) {
      var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
      if (!SR) {
        micBtn.setAttribute('disabled', 'disabled');
        micBtn.setAttribute('title', 'Voice recognition not supported in this browser');
      } else {
        micBtn.addEventListener('click', function () {
          try {
            var rec = new SR();
            rec.lang = (window.HKI18n && window.HKI18n.get() === 'hi') ? 'hi-IN' : 'en-IN';
            rec.interimResults = false;
            rec.maxAlternatives = 1;
            micBtn.textContent = 'Listening...';
            rec.onresult = function (evt) {
              var heard = String((evt.results[0] && evt.results[0][0] && evt.results[0][0].transcript) || '').toLowerCase();
              var code = null;
              if (heard.indexOf('six') !== -1 || heard.indexOf('6') !== -1 || heard.indexOf('chhakka') !== -1) code = 'six';
              else if (heard.indexOf('four') !== -1 || heard.indexOf('4') !== -1 || heard.indexOf('chauka') !== -1) code = 'four';
              else if (heard.indexOf('wicket') !== -1 || heard.indexOf('out') !== -1) code = 'wicket';
              else if (heard.indexOf('wide') !== -1) code = 'wide';
              else if (heard.indexOf('no ball') !== -1) code = 'nb';
              else if (heard.indexOf('two') !== -1 || heard.indexOf('2') !== -1) code = '2';
              else if (heard.indexOf('one') !== -1 || heard.indexOf('single') !== -1 || heard.indexOf('1') !== -1) code = '1';
              else if (heard.indexOf('dot') !== -1 || heard.indexOf('zero') !== -1) code = 'dot';
              if (code) {
                var target = document.querySelector('[data-sim-shot="' + code + '"]');
                if (target) target.click();
              }
            };
            rec.onend = function () { micBtn.textContent = 'Mic Score'; };
            rec.onerror = function () { micBtn.textContent = 'Mic Score'; };
            rec.start();
          } catch (e) {
            micBtn.textContent = 'Mic Score';
          }
        });
      }
    }
  }

  function initCopyButtons() {
    document.querySelectorAll('[data-copy-text-target]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var id = btn.getAttribute('data-copy-text-target');
        var src = id ? document.getElementById(id) : null;
        if (!src) return;
        var text = (src.value !== undefined) ? src.value : (src.textContent || '');
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(text).then(function () {
            var old = btn.textContent;
            btn.textContent = 'Copied!';
            window.setTimeout(function () { btn.textContent = old; }, 1600);
          }).catch(function () {});
        }
      });
    });
  }

  // Interactive Manhattan / Worm SVG Chart Updater on /3d-stadium
  function initMiniCharts() {
    var manhattan = document.getElementById('hkManhattanSvg');
    if (!manhattan) return;
    var overData = [6, 11, 8, 14, 7, 12, 9, 10, 5, 13, 8, 9, 11, 7, 10, 14];
    var oppData =  [8, 9, 12, 7, 10, 15, 6, 11, 12, 9, 8, 10, 13, 14, 11, 12];
    var ns = 'http://www.w3.org/2000/svg';

    function draw() {
      while (manhattan.firstChild) manhattan.removeChild(manhattan.firstChild);
      var maxV = 20;
      var w = 440, h = 130, pad = 20;
      var step = (w - pad * 2) / overData.length;
      overData.forEach(function (val, idx) {
        var x = pad + idx * step + 2;
        var bh1 = (Math.min(maxV, oppData[idx] || 0) / maxV) * (h - 28);
        var bh2 = (Math.min(maxV, val) / maxV) * (h - 28);

        var r1 = document.createElementNS(ns, 'rect');
        r1.setAttribute('x', String(x));
        r1.setAttribute('y', String(h - 18 - bh1));
        r1.setAttribute('width', String(Math.max(4, step * 0.36)));
        r1.setAttribute('height', String(bh1));
        r1.setAttribute('fill', '#f97316');
        r1.setAttribute('opacity', '0.72');
        r1.setAttribute('rx', '2');
        manhattan.appendChild(r1);

        var r2 = document.createElementNS(ns, 'rect');
        r2.setAttribute('x', String(x + step * 0.4));
        r2.setAttribute('y', String(h - 18 - bh2));
        r2.setAttribute('width', String(Math.max(4, step * 0.36)));
        r2.setAttribute('height', String(bh2));
        r2.setAttribute('fill', '#0284c7');
        r2.setAttribute('rx', '2');
        manhattan.appendChild(r2);

        if ((idx + 1) % 2 === 0 || idx === 0) {
          var tx = document.createElementNS(ns, 'text');
          tx.setAttribute('x', String(x + step * 0.35));
          tx.setAttribute('y', String(h - 4));
          tx.setAttribute('text-anchor', 'middle');
          tx.setAttribute('font-size', '9');
          tx.setAttribute('fill', '#64748b');
          tx.textContent = String(idx + 1);
          manhattan.appendChild(tx);
        }
      });
    }
    draw();
  }

  document.addEventListener('DOMContentLoaded', function () {
    initVoiceControls();
    initCopyButtons();
    initMiniCharts();
  });
})();
