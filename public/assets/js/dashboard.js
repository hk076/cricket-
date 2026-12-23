/* Cricket Tournament Management Platform — HK COMPUTERS – RUNIJA
 * Phase 4 Organizer Dashboard Client Interactions (Vanilla JS, ES6+)
 * Safe DOM rendering exclusively via document.createElement + textContent (zero innerHTML).
 * Never sends organization_id from client; backend uses verified session TenantContext.
 */
(function () {
  'use strict';

  var form = document.getElementById('hkMatchDirectoryForm');
  var searchInput = document.getElementById('hkMatchSearch');
  var filterSelect = document.getElementById('hkMatchFilter');
  var resetBtn = document.getElementById('hkMatchReset');
  var tbody = document.getElementById('hkMatchTableBody');
  var loadingEl = document.getElementById('hkMatchLoading');
  var emptyEl = document.getElementById('hkMatchEmpty');
  var errorEl = document.getElementById('hkMatchError');
  var errorTextEl = document.getElementById('hkMatchErrorText');
  var paginationWrap = document.getElementById('hkMatchPagination');
  var metaEl = document.getElementById('hkMatchMeta');
  var tableWrap = document.getElementById('hkMatchTableWrap');

  if (!form || !tbody) {
    return;
  }

  var state = {
    search: searchInput ? searchInput.value.trim() : '',
    filter: filterSelect ? filterSelect.value : 'all',
    page: parseInt(form.getAttribute('data-page') || '1', 10) || 1,
    perPage: parseInt(form.getAttribute('data-per-page') || '10', 10) || 10,
    debounceTimer: null,
    controller: null
  };

  function statusClass(status) {
    if (status === 'live' || status === 'innings_break' || status === 'super_over') {
      return 'hk-status-pill hk-status-live';
    }
    if (status === 'scheduled' || status === 'toss') {
      return 'hk-status-pill hk-status-upcoming';
    }
    if (status === 'completed' || status === 'tied' || status === 'no_result') {
      return 'hk-status-pill hk-status-completed';
    }
    return 'hk-status-pill hk-status-other';
  }

  function formatStatusLabel(status) {
    return String(status || 'unknown').replace(/_/g, ' ');
  }

  function formatUtcDate(value) {
    if (!value) {
      return 'TBD';
    }
    var iso = String(value).replace(' ', 'T');
    if (!/Z|[+-]\d{2}:?\d{2}$/.test(iso)) iso += 'Z';
    var d = new Date(iso);
    if (isNaN(d.getTime())) {
      return String(value).replace('T', ' ').slice(0, 16) + ' UTC';
    }
    try {
      return d.toLocaleString('en-IN', { timeZone: 'Asia/Kolkata', day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: true }) + ' IST';
    } catch (e) {
      return String(value).replace('T', ' ').slice(0, 16) + ' UTC';
    }
  }

  function setViewState(mode, message) {
    if (loadingEl) loadingEl.classList.toggle('d-none', mode !== 'loading');
    if (errorEl) errorEl.classList.toggle('d-none', mode !== 'error');
    if (emptyEl) emptyEl.classList.toggle('d-none', mode !== 'empty');
    if (tableWrap) tableWrap.classList.toggle('d-none', mode !== 'data');
    if (mode === 'error' && errorTextEl && message) {
      errorTextEl.textContent = message;
    }
  }

  function clearNode(node) {
    while (node.firstChild) {
      node.removeChild(node.firstChild);
    }
  }

  function createCell(text, className) {
    var td = document.createElement('td');
    if (className) td.className = className;
    td.textContent = text;
    return td;
  }

  function renderRows(items) {
    clearNode(tbody);
    items.forEach(function (match) {
      var tr = document.createElement('tr');

      var matchTd = document.createElement('td');
      var titleDiv = document.createElement('div');
      titleDiv.className = 'fw-semibold';
      var vsText = (match.team_a_name || 'Team A') + ' vs ' + (match.team_b_name || 'Team B');
      titleDiv.textContent = match.title ? match.title : vsText;
      matchTd.appendChild(titleDiv);

      var subDiv = document.createElement('div');
      subDiv.className = 'small text-muted';
      subDiv.textContent = match.match_number ? 'Match #' + match.match_number + ' · ' + vsText : vsText;
      matchTd.appendChild(subDiv);
      tr.appendChild(matchTd);

      tr.appendChild(createCell(match.tournament_name || '—', 'text-nowrap'));
      tr.appendChild(createCell(match.venue_name || 'TBD', ''));
      tr.appendChild(createCell(formatUtcDate(match.completed_at_utc || match.scheduled_at_utc), 'small text-nowrap'));

      var statusTd = document.createElement('td');
      var badge = document.createElement('span');
      badge.className = statusClass(match.status);
      badge.textContent = formatStatusLabel(match.status);
      statusTd.appendChild(badge);
      tr.appendChild(statusTd);

      tr.appendChild(createCell(match.result_summary || '—', 'small text-muted'));
      tbody.appendChild(tr);
    });
  }

  function renderPagination(page, totalPages, total) {
    if (metaEl) {
      metaEl.textContent = 'Showing page ' + page + ' of ' + totalPages + ' (' + total + ' total matches)';
    }
    if (!paginationWrap) return;
    clearNode(paginationWrap);
    if (totalPages <= 1) return;

    function addButton(label, targetPage, disabled, active) {
      var li = document.createElement('li');
      li.className = 'page-item' + (disabled ? ' disabled' : '') + (active ? ' active' : '');
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'page-link';
      btn.textContent = label;
      btn.disabled = disabled;
      btn.addEventListener('click', function () {
        if (!disabled && targetPage !== state.page) {
          state.page = targetPage;
          fetchMatches();
        }
      });
      li.appendChild(btn);
      paginationWrap.appendChild(li);
    }

    addButton('Prev', Math.max(1, page - 1), page <= 1, false);
    var start = Math.max(1, page - 2);
    var end = Math.min(totalPages, page + 2);
    for (var p = start; p <= end; p++) {
      addButton(String(p), p, false, p === page);
    }
    addButton('Next', Math.min(totalPages, page + 1), page >= totalPages, false);
  }

  function updateStatCard(key, value) {
    var el = document.querySelector('[data-stat-key="' + key + '"]');
    if (el && typeof value === 'number') {
      el.textContent = value.toLocaleString();
    }
  }

  function syncUrl() {
    if (!window.history || !window.history.replaceState) return;
    var url = new URL(window.location.href);
    if (state.search) url.searchParams.set('search', state.search);
    else url.searchParams.delete('search');
    if (state.filter && state.filter !== 'all') url.searchParams.set('filter', state.filter);
    else url.searchParams.delete('filter');
    if (state.page > 1) url.searchParams.set('page', String(state.page));
    else url.searchParams.delete('page');
    window.history.replaceState({}, '', url.toString());
  }

  function fetchMatches() {
    if (state.controller) {
      state.controller.abort();
    }
    state.controller = typeof AbortController === 'function' ? new AbortController() : null;

    var params = new URLSearchParams();
    if (state.search) params.set('search', state.search);
    params.set('filter', state.filter || 'all');
    params.set('page', String(state.page));
    params.set('per_page', String(state.perPage));

    setViewState('loading');

    var options = {
      method: 'GET',
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json' }
    };
    if (state.controller) {
      options.signal = state.controller.signal;
    }

    fetch('/api/v1/dashboard?' + params.toString(), options)
      .then(function (res) {
        return res.json().then(function (payload) {
          return { ok: res.ok, status: res.status, payload: payload };
        });
      })
      .then(function (result) {
        if (!result.ok || !result.payload || !result.payload.success) {
          var msg = (result.payload && result.payload.message) ? result.payload.message : 'Unable to load dashboard matches right now.';
          setViewState('error', msg);
          return;
        }
        var data = result.payload.data || {};
        var counts = data.counts || {};
        Object.keys(counts).forEach(function (k) {
          updateStatCard(k, counts[k]);
        });

        var dir = data.match_directory || {};
        var items = Array.isArray(dir.items) ? dir.items : [];
        var total = Number(dir.total || 0);
        var page = Number(dir.page || 1);
        var totalPages = Number(dir.total_pages || 1);

        renderPagination(page, totalPages, total);
        syncUrl();

        if (items.length === 0) {
          setViewState('empty');
          return;
        }
        renderRows(items);
        setViewState('data');
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        setViewState('error', 'Network error while loading matches. Please retry.');
      });
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    state.search = searchInput ? searchInput.value.trim() : '';
    state.filter = filterSelect ? filterSelect.value : 'all';
    state.page = 1;
    fetchMatches();
  });

  if (searchInput) {
    searchInput.addEventListener('input', function () {
      clearTimeout(state.debounceTimer);
      state.debounceTimer = setTimeout(function () {
        state.search = searchInput.value.trim();
        state.page = 1;
        fetchMatches();
      }, 300);
    });
  }

  if (filterSelect) {
    filterSelect.addEventListener('change', function () {
      state.filter = filterSelect.value;
      state.page = 1;
      fetchMatches();
    });
  }

  if (resetBtn) {
    resetBtn.addEventListener('click', function () {
      if (searchInput) searchInput.value = '';
      if (filterSelect) filterSelect.value = 'all';
      state.search = '';
      state.filter = 'all';
      state.page = 1;
      fetchMatches();
    });
  }
})();
