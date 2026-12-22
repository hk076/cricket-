/**
 * HK Cricket Live — Global Hindi / English Language Switcher (Zero dependencies)
 * Translates key UI navigation, headings, tabs, buttons & labels cleanly via textContent.
 */
(function () {
  'use strict';

  var STORAGE_KEY = 'hk_cricket_lang';

  var HI_DICT = {
    'Live Scores': 'लाइव स्कोर',
    'Schedule': 'शेड्यूल',
    'Results': 'परिणाम',
    'Series': 'टूर्नामेंट',
    '3D Match Center': '3D मैच सेंटर',
    '3D Center': '3D सेंटर',
    'Tools': 'टूल्स',
    'Get App': 'ऐप पाएं',
    'Download App': 'ऐप डाउनलोड करें',
    'Home': 'होम',
    '3D': '3D',
    'DLS Calc': 'DLS कैलकुलेटर',
    'DLS Calculator': 'DLS कैलकुलेटर',
    'Poster': 'पोस्टर मेकर',
    'Poster Generator': 'पोस्टर मेकर',
    'About': 'परिचय',
    'Contact': 'संपर्क',
    'Admin': 'एडमिन',
    'Admin Portal': 'एडमिन पोर्टल',
    'Admin Backend →': 'एडमिन बैकएंड →',
    'Live Matches': 'लाइव मैच',
    'Featured Tournaments': 'प्रमुख टूर्नामेंट',
    'Upcoming Fixtures': 'आगामी मैच',
    'Recent Results': 'हालिया परिणाम',
    'Open 3D Match Center': '3D मैच सेंटर खोलें',
    'Full Broadcast →': 'पूरा ब्रॉडकास्ट →',
    'Watch Live →': 'लाइव देखें →',
    'Live & Commentary': 'लाइव और कमेंट्री',
    'Scorecard': 'स्कोरकार्ड',
    'Playing XI': 'प्लेइंग XI',
    'Pitch & Info': 'पिच और जानकारी',
    'Ball-by-Ball Commentary': 'बॉल-बाय-बॉल कमेंट्री',
    'Partnership & Equations': 'साझेदारी और समीकरण',
    'This Over': 'इस ओवर में',
    'WIN PROBABILITY': 'जीत की संभावना',
    '3D Stadium': '3D स्टेडियम',
    'Hawk-Eye Pitch': 'हॉक-आई पिच',
    'Wagon Wheel 360°': 'वैगन व्हील 360°',
    'Dot': 'डॉट',
    'Reset': 'रीसेट',
    'Batter': 'बल्लेबाज़',
    'Bowler': 'गेंदबाज़',
    'Live': 'लाइव',
    'Upcoming': 'आगामी',
    'Result': 'परिणाम',
    'Search': 'खोजें',
    'Filter': 'फ़िल्टर',
    'Voice ON': 'आवाज़ चालू',
    'Voice OFF': 'आवाज़ बंद'
  };

  function getLang() {
    try { return window.localStorage.getItem(STORAGE_KEY) === 'hi' ? 'hi' : 'en'; }
    catch (e) { return 'en'; }
  }

  function setLang(lang) {
    try { window.localStorage.setItem(STORAGE_KEY, lang); } catch (e) {}
    applyLang(lang);
  }

  function applyLang(lang) {
    document.documentElement.setAttribute('lang', lang === 'hi' ? 'hi' : 'en');
    var nodes = document.querySelectorAll('a, button, h2, h3, th, span, div.small');
    nodes.forEach(function (el) {
      if (el.children.length > 0 && !el.hasAttribute('data-i18n-en')) return;
      var current = el.getAttribute('data-i18n-en');
      if (current === null) {
        var raw = (el.textContent || '').trim();
        if (HI_DICT[raw]) {
          el.setAttribute('data-i18n-en', raw);
          current = raw;
        }
      }
      if (current !== null && HI_DICT[current]) {
        el.textContent = lang === 'hi' ? HI_DICT[current] : current;
      }
    });

    document.querySelectorAll('[data-lang-toggle]').forEach(function (btn) {
      btn.textContent = lang === 'hi' ? 'EN' : 'हिं';
      btn.setAttribute('title', lang === 'hi' ? 'Switch to English' : 'हिंदी में देखें');
    });
  }

  window.HKI18n = { get: getLang, set: setLang, toggle: function () { setLang(getLang() === 'hi' ? 'en' : 'hi'); } };

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-lang-toggle]').forEach(function (btn) {
      btn.addEventListener('click', function () { window.HKI18n.toggle(); });
    });
    if (getLang() === 'hi') applyLang('hi');
  });
})();
