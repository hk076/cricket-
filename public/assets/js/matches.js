/* Phase 7 — DOM-Safe Match & Fixture Form Helpers
 * Strictly zero innerHTML, eval, or browser alert calls.
 */
(function () {
  'use strict';

  function parseMeta(el) {
    if (!el || !el.dataset || !el.dataset.tournamentMeta) return [];
    try {
      const parsed = JSON.parse(el.dataset.tournamentMeta);
      return Array.isArray(parsed) ? parsed : [];
    } catch (_) {
      return [];
    }
  }

  function repopulateSelect(selectEl, items, valueKey, labelFn, placeholderText, preserveValue) {
    if (!selectEl) return;
    const current = preserveValue || selectEl.dataset.selected || selectEl.value || '';
    while (selectEl.firstChild) {
      selectEl.removeChild(selectEl.firstChild);
    }

    if (placeholderText !== null) {
      const emptyOpt = document.createElement('option');
      emptyOpt.value = '';
      emptyOpt.textContent = placeholderText;
      selectEl.appendChild(emptyOpt);
    }

    items.forEach(function (item) {
      const opt = document.createElement('option');
      opt.value = String(item[valueKey] || '');
      opt.textContent = String(labelFn(item));
      if (opt.value && opt.value === current) {
        opt.selected = true;
      }
      selectEl.appendChild(opt);
    });
  }

  function initCascadingForm(container) {
    const tournaments = parseMeta(container);
    const tournSelect = container.querySelector('[data-role="tournament-select"]');
    if (!tournSelect || tournaments.length === 0) return;

    const stageSelect = container.querySelector('[data-role="stage-select"]');
    const groupSelect = container.querySelector('[data-role="group-select"]');
    const teamASelect = container.querySelector('[data-role="team-a-select"]');
    const teamBSelect = container.querySelector('[data-role="team-b-select"]');
    const oversInput = container.querySelector('[data-role="overs-input"]');
    const bpoInput = container.querySelector('[data-role="bpo-input"]');

    function applyTournament(keepExistingValues) {
      const uuid = tournSelect.value;
      const t = tournaments.find(function (row) { return row.uuid === uuid; });
      const stages = t && Array.isArray(t.stages) ? t.stages : [];
      const groups = t && Array.isArray(t.groups) ? t.groups : [];
      const teams = t && Array.isArray(t.teams) ? t.teams : [];

      repopulateSelect(stageSelect, stages, 'uuid', function (s) { return s.name; }, '— Optional Stage —', keepExistingValues ? undefined : '');
      repopulateSelect(groupSelect, groups, 'uuid', function (g) { return g.name; }, '— Optional Group —', keepExistingValues ? undefined : '');
      repopulateSelect(teamASelect, teams, 'uuid', function (tm) { return tm.name + ' (' + tm.short_name + ')'; }, 'Select Team A', keepExistingValues ? undefined : '');
      repopulateSelect(teamBSelect, teams, 'uuid', function (tm) { return tm.name + ' (' + tm.short_name + ')'; }, 'Select Team B', keepExistingValues ? undefined : '');

      if (t && !keepExistingValues) {
        if (oversInput && t.overs_per_innings) oversInput.value = String(t.overs_per_innings);
        if (bpoInput && t.balls_per_over) bpoInput.value = String(t.balls_per_over);
      }
    }

    tournSelect.addEventListener('change', function () {
      applyTournament(false);
    });
    applyTournament(true);
  }

  function initPlayingXiCounters() {
    document.querySelectorAll('[data-playing-xi-form]').forEach(function (form) {
      const badge = form.querySelector('[data-xi-counter]');
      const checkboxes = form.querySelectorAll('input[name="playing_xi[]"]');
      if (!badge || checkboxes.length === 0) return;

      function update() {
        let count = 0;
        checkboxes.forEach(function (cb) {
          if (cb.checked) count++;
        });
        badge.textContent = count + ' / 11 XI';
        badge.className = count > 11
          ? 'hk-status-pill hk-status-live'
          : (count === 11 ? 'hk-status-pill hk-status-completed' : 'hk-status-pill hk-status-upcoming');
      }

      checkboxes.forEach(function (cb) {
        cb.addEventListener('change', update);
      });
      update();
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-tournament-meta]').forEach(initCascadingForm);
    initPlayingXiCounters();
  });
})();
