/* Phase 8 + Phase 11 — DOM-Safe Mobile-First Live Cricket Scoring Console
 * Strictly zero innerHTML, outerHTML, document.write, eval, window.alert, or window.open.
 * Generates unique idempotency_key (event_uuid) for every delivery submission.
 * Preserves Phase 11 IndexedDB offline queue ordering (queue-head guard) & conflict handling.
 * Powers quick runs keypad, extras modifier drawer, interactive wicket panel,
 * one-tap strike swap, bowler rotation, and desktop keyboard shortcuts.
 */
(function () {
  'use strict';

  var FREE_HIT_ALLOWED = ['run_out', 'retired_hurt', 'retired_out', 'obstructing_field', 'hit_ball_twice'];
  var NO_BALL_ALLOWED = ['run_out', 'retired_hurt', 'retired_out', 'obstructing_field', 'hit_ball_twice'];
  var WIDE_ALLOWED = ['stumped', 'hit_wicket', 'run_out', 'retired_hurt', 'retired_out', 'obstructing_field'];
  var NON_STRIKER_ALLOWED = ['run_out', 'retired_hurt', 'retired_out'];
  var FIELDER_TYPES = ['caught', 'stumped', 'run_out'];

  function generateKey() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
      return 'ball_' + window.crypto.randomUUID();
    }
    return 'ball_' + Date.now() + '_' + Math.random().toString(36).slice(2, 10);
  }

  function readCsrf() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? String(meta.getAttribute('content') || '') : '';
  }

  document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('hkScoringForm');
    if (!form) return;

    var idemInput = document.getElementById('hkIdemKey');
    var extraInput = document.getElementById('hkExtraType');
    var runsBatterInput = document.getElementById('hkRunsBatter');
    var runsExtraInput = document.getElementById('hkRunsExtra');
    var runsPenaltyInput = document.getElementById('hkRunsPenalty');
    var boundaryInput = document.getElementById('hkIsBoundary');
    var crossedInput = document.getElementById('hkCrossedOnWicket');

    var consoleAlert = document.getElementById('hkConsoleAlert');
    var extrasPanel = document.getElementById('hkExtrasPanel');
    var toggleExtrasBtn = document.getElementById('hkToggleExtras');
    var closeExtrasBtn = document.getElementById('hkCloseExtras');

    var wicketPanel = document.getElementById('hkWicketPanel');
    var toggleWicketBtn = document.getElementById('hkToggleWicket');
    var closeWicketBtn = document.getElementById('hkCloseWicket');
    var dismissalSelect = document.getElementById('hkDismissalSelect');
    var dismissedSelect = document.getElementById('hkDismissedSelect');
    var fielderWrap = document.getElementById('hkFielderWrap');
    var customExtraSel = document.getElementById('hkCustomExtra');
    var wicketRunsSel = document.getElementById('hkWicketRuns');
    var crossedCheck = document.getElementById('hkCrossedCheck');
    var crossedWrap = document.getElementById('hkCrossedWrap');
    var dismissalButtons = Array.prototype.slice.call(form.querySelectorAll('[data-dismissal-type]'));

    var swapStrikeBtn = document.getElementById('hkSwapStrikeBtn');
    var focusBowlerBtn = document.getElementById('hkFocusBowlerBtn');
    var bowlerPanel = document.getElementById('hkBowlerPanel');
    var bowlerButtons = Array.prototype.slice.call(document.querySelectorAll('[data-rotate-bowler]'));
    var quickPlayersForm = document.getElementById('hkQuickPlayersForm');
    var qpStriker = document.getElementById('hkQpStriker');
    var qpNonStriker = document.getElementById('hkQpNonStriker');
    var qpBowler = document.getElementById('hkQpBowler');

    var matchUuid = String(form.getAttribute('data-match-uuid') || '');
    var inningsUuid = String(form.getAttribute('data-innings-uuid') || '');
    var stateVersion = Number(form.getAttribute('data-state-version') || 0);
    var apiBallUrl = String(form.getAttribute('data-api-ball-url') || '');
    var apiPlayersUrl = String(form.getAttribute('data-api-players-url') || '');
    var strikerId = Number(form.getAttribute('data-striker-id') || 0);
    var nonStrikerId = Number(form.getAttribute('data-non-striker-id') || 0);
    var bowlerId = Number(form.getAttribute('data-bowler-id') || 0);
    var isFreeHit = form.getAttribute('data-free-hit') === '1';
    var submitting = false;

    function showConsoleAlert(message, tone) {
      if (!consoleAlert) return;
      consoleAlert.textContent = String(message || '');
      consoleAlert.className = 'alert small py-2 px-3 mb-3 alert-' + (tone || 'danger');
    }

    function clearConsoleAlert() {
      if (!consoleAlert) return;
      consoleAlert.textContent = '';
      consoleAlert.className = 'alert small py-2 px-3 mb-3 d-none';
    }

    function setControlsDisabled(disabled) {
      form.querySelectorAll('button').forEach(function (b) {
        b.disabled = disabled;
      });
      if (swapStrikeBtn) swapStrikeBtn.disabled = disabled;
      bowlerButtons.forEach(function (b) {
        if (!b.classList.contains('is-locked')) {
          b.disabled = disabled;
        }
      });
    }

    function openPanel(panel, toggleBtn, shouldOpen) {
      if (!panel) return;
      if (shouldOpen) {
        panel.classList.remove('d-none');
      } else {
        panel.classList.add('d-none');
      }
      if (toggleBtn) {
        toggleBtn.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
      }
    }

    function syncDismissalUi() {
      var selectedType = dismissalSelect ? String(dismissalSelect.value || '') : '';
      var selectedExtra = customExtraSel ? String(customExtraSel.value || 'none') : 'none';

      // Highlight active dismissal button & disable legally disallowed choices
      dismissalButtons.forEach(function (btn) {
        var dtype = String(btn.getAttribute('data-dismissal-type') || '');
        var allowed = true;
        if (isFreeHit && FREE_HIT_ALLOWED.indexOf(dtype) === -1) allowed = false;
        if (selectedExtra === 'no_ball' && NO_BALL_ALLOWED.indexOf(dtype) === -1) allowed = false;
        if (selectedExtra === 'wide' && WIDE_ALLOWED.indexOf(dtype) === -1) allowed = false;
        btn.disabled = !allowed;
        btn.classList.toggle('is-selected', dtype === selectedType && allowed);
      });

      // Fielder selector emphasis
      if (fielderWrap) {
        var needsFielder = (selectedType === '' || FIELDER_TYPES.indexOf(selectedType) !== -1);
        fielderWrap.classList.toggle('d-none', !needsFielder);
      }

      // Non-striker option allowed only for run_out / retired_*
      if (dismissedSelect && nonStrikerId > 0) {
        var nsOption = dismissedSelect.querySelector('option[value="' + nonStrikerId + '"]');
        if (nsOption) {
          var canDismissNonStriker = (selectedType === '' || NON_STRIKER_ALLOWED.indexOf(selectedType) !== -1);
          nsOption.disabled = !canDismissNonStriker;
          if (!canDismissNonStriker && Number(dismissedSelect.value) === nonStrikerId) {
            dismissedSelect.value = String(strikerId);
          }
        }
      }

      // Show "Batters crossed" toggle primarily for run_out
      if (crossedWrap) {
        crossedWrap.classList.toggle('d-none', selectedType !== 'run_out');
      }
    }

    function applyWicketFormInputs() {
      if (!wicketPanel || wicketPanel.classList.contains('d-none')) return;
      var extraType = customExtraSel ? String(customExtraSel.value || 'none') : 'none';
      var runsVal = wicketRunsSel ? Number(wicketRunsSel.value || 0) : 0;

      if (extraInput) extraInput.value = extraType;
      if (runsPenaltyInput) runsPenaltyInput.value = '0';
      if (boundaryInput) boundaryInput.value = '0';

      if (extraType === 'wide' || extraType === 'bye' || extraType === 'leg_bye') {
        if (runsBatterInput) runsBatterInput.value = '0';
        if (runsExtraInput) runsExtraInput.value = String(runsVal);
      } else {
        if (runsBatterInput) runsBatterInput.value = String(runsVal);
        if (runsExtraInput) runsExtraInput.value = '0';
      }

      if (crossedInput) {
        crossedInput.value = (crossedCheck && crossedCheck.checked) ? '1' : '0';
      }
    }

    function collectDeliveryPayload(eventUuid) {
      var fd = new FormData(form);
      var dismissalType = String(fd.get('dismissal_type') || '');
      var dismissedId = fd.get('dismissed_player_id') ? Number(fd.get('dismissed_player_id')) : null;
      var fielderId = fd.get('fielder_player_id') ? Number(fd.get('fielder_player_id')) : null;

      var payload = {
        event_uuid: eventUuid,
        idempotency_key: eventUuid,
        innings_uuid: inningsUuid,
        expected_state_version: Number(fd.get('expected_state_version') || stateVersion || 0),
        extra_type: String(fd.get('extra_type') || 'none'),
        runs_batter: Number(fd.get('runs_batter') || 0),
        runs_extra: Number(fd.get('runs_extra') || 0),
        runs_penalty: Number(fd.get('runs_penalty') || 0),
        is_boundary: Number(fd.get('is_boundary') || 0) ? 1 : 0,
        crossed_on_wicket: Number(fd.get('crossed_on_wicket') || 0) ? 1 : 0,
        incoming_batter_player_id: fd.get('incoming_batter_player_id') ? Number(fd.get('incoming_batter_player_id')) : null
      };

      // Send canonical nested `wicket` object (matches ScoringEngine::recordBall contract)
      if (dismissalType !== '') {
        payload.wicket = {
          dismissal_type: dismissalType,
          dismissed_player_id: dismissedId || strikerId,
          fielder_player_id: fielderId
        };
      }
      return payload;
    }

    function resetTransientInputs() {
      if (idemInput) idemInput.value = '';
      if (extraInput) extraInput.value = 'none';
      if (runsBatterInput) runsBatterInput.value = '0';
      if (runsExtraInput) runsExtraInput.value = '0';
      if (runsPenaltyInput) runsPenaltyInput.value = '0';
      if (boundaryInput) boundaryInput.value = '0';
      if (crossedInput) crossedInput.value = '0';
    }

    function enqueueOffline(payload) {
      if (!window.HKOfflineScoring || typeof window.HKOfflineScoring.enqueue !== 'function') {
        submitting = false;
        setControlsDisabled(false);
        showConsoleAlert('Offline queue is unavailable. Check connectivity and try again.', 'danger');
        return;
      }
      window.HKOfflineScoring.enqueue(matchUuid, inningsUuid, payload, payload.expected_state_version)
        .finally(function () {
          resetTransientInputs();
          submitting = false;
          setControlsDisabled(false);
        });
    }

    function submitDelivery() {
      if (submitting) return;
      clearConsoleAlert();
      submitting = true;

      var eventUuid = (idemInput && idemInput.value) ? String(idemInput.value) : generateKey();
      if (idemInput) idemInput.value = eventUuid;

      var payload = collectDeliveryPayload(eventUuid);
      setControlsDisabled(true);

      // Fast offline path: persist ball in IndexedDB without losing it
      if (!navigator.onLine && window.HKOfflineScoring && matchUuid && inningsUuid) {
        enqueueOffline(payload);
        return;
      }

      // Queue-head guard: never jump ahead of unsynced offline events in IndexedDB
      if (apiBallUrl && window.fetch && window.HKOfflineScoring && matchUuid && inningsUuid) {
        var queueCheck = typeof window.HKOfflineScoring.listForMatch === 'function'
          ? window.HKOfflineScoring.listForMatch(matchUuid, inningsUuid).catch(function () { return []; })
          : Promise.resolve([]);

        queueCheck.then(function (queuedRows) {
          var hasUnsynced = Array.isArray(queuedRows) && queuedRows.some(function (r) {
            return r.status !== 'synced';
          });
          if (hasUnsynced) {
            enqueueOffline(payload);
            return null;
          }

          return fetch(apiBallUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
              'Content-Type': 'application/json',
              'Accept': 'application/json',
              'X-CSRF-Token': readCsrf()
            },
            body: JSON.stringify(payload)
          })
            .then(function (res) {
              return res.json().catch(function () {
                return { success: false, message: 'Unexpected server response.' };
              }).then(function (json) {
                return { status: res.status, json: json || {} };
              });
            })
            .then(function (resp) {
              var envelope = resp.json || {};
              var data = (envelope.data && typeof envelope.data === 'object') ? envelope.data : envelope;
              if (resp.status >= 200 && resp.status < 300 && (data.ok || envelope.success)) {
                if (data.innings_ended && matchUuid) {
                  // Innings over: drop ?innings= so the panel opens the next innings to start.
                  window.location.href = '/scoring/' + encodeURIComponent(matchUuid);
                  return;
                }
                window.location.reload();
                return;
              }
              var errMsg = String(data.message || envelope.message || 'Could not record delivery.');
              showConsoleAlert(errMsg, 'danger');
              if (window.HKOfflineScoring && typeof window.HKOfflineScoring.updateStatusBar === 'function') {
                window.HKOfflineScoring.updateStatusBar(errMsg, 'danger');
              }
              resetTransientInputs();
              submitting = false;
              setControlsDisabled(false);
            })
            .catch(function () {
              // Network drop mid-flight: save with SAME event_uuid so retry is idempotent
              enqueueOffline(payload);
            });
        });
        return;
      }

      // Classic form fallback
      form.submit();
    }

    function updatePlayers(opts) {
      if (submitting) return;
      clearConsoleAlert();
      if (!navigator.onLine) {
        showConsoleAlert('Cannot rotate players while offline. Reconnect first.', 'warning');
        return;
      }

      submitting = true;
      setControlsDisabled(true);

      var bodyPayload = { innings_uuid: inningsUuid };
      if (opts.striker_player_id) bodyPayload.striker_player_id = Number(opts.striker_player_id);
      if (opts.non_striker_player_id) bodyPayload.non_striker_player_id = Number(opts.non_striker_player_id);
      if (opts.bowler_player_id) bodyPayload.bowler_player_id = Number(opts.bowler_player_id);

      if (apiPlayersUrl && window.fetch) {
        fetch(apiPlayersUrl, {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-Token': readCsrf()
          },
          body: JSON.stringify(bodyPayload)
        })
          .then(function (res) {
            return res.json().catch(function () {
              return { success: false, message: 'Unexpected server response.' };
            }).then(function (json) {
              return { status: res.status, json: json || {} };
            });
          })
          .then(function (resp) {
            var env = resp.json || {};
            if (resp.status >= 200 && resp.status < 300 && env.success) {
              window.location.reload();
              return;
            }
            showConsoleAlert(String(env.message || 'Could not update active players.'), 'danger');
            submitting = false;
            setControlsDisabled(false);
          })
          .catch(function () {
            if (quickPlayersForm) {
              if (qpStriker) qpStriker.value = opts.striker_player_id ? String(opts.striker_player_id) : '';
              if (qpNonStriker) qpNonStriker.value = opts.non_striker_player_id ? String(opts.non_striker_player_id) : '';
              if (qpBowler) qpBowler.value = opts.bowler_player_id ? String(opts.bowler_player_id) : '';
              quickPlayersForm.submit();
              return;
            }
            showConsoleAlert('Network error while updating players.', 'danger');
            submitting = false;
            setControlsDisabled(false);
          });
        return;
      }

      if (quickPlayersForm) {
        if (qpStriker) qpStriker.value = opts.striker_player_id ? String(opts.striker_player_id) : '';
        if (qpNonStriker) qpNonStriker.value = opts.non_striker_player_id ? String(opts.non_striker_player_id) : '';
        if (qpBowler) qpBowler.value = opts.bowler_player_id ? String(opts.bowler_player_id) : '';
        quickPlayersForm.submit();
      }
    }

    // Quick ball buttons (runs + preset extras + extras drawer chips)
    form.querySelectorAll('[data-quick-ball]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        // Ensure quick run/extra taps never accidentally attach a stale wicket selection
        if (dismissalSelect) dismissalSelect.value = '';
        if (crossedInput) crossedInput.value = '0';
        openPanel(wicketPanel, toggleWicketBtn, false);

        if (extraInput) extraInput.value = btn.dataset.quickBall || 'none';
        if (runsBatterInput) runsBatterInput.value = btn.dataset.runs || '0';
        if (runsExtraInput) runsExtraInput.value = btn.dataset.extra || '0';
        if (runsPenaltyInput) runsPenaltyInput.value = btn.dataset.penalty || '0';
        if (boundaryInput) boundaryInput.value = btn.dataset.boundary || '0';
        submitDelivery();
      });
    });

    // Extras drawer toggle
    if (toggleExtrasBtn && extrasPanel) {
      toggleExtrasBtn.addEventListener('click', function () {
        var willOpen = extrasPanel.classList.contains('d-none');
        openPanel(wicketPanel, toggleWicketBtn, false);
        openPanel(extrasPanel, toggleExtrasBtn, willOpen);
      });
    }
    if (closeExtrasBtn && extrasPanel) {
      closeExtrasBtn.addEventListener('click', function () {
        openPanel(extrasPanel, toggleExtrasBtn, false);
      });
    }

    // Wicket drawer toggle
    if (toggleWicketBtn && wicketPanel) {
      toggleWicketBtn.addEventListener('click', function () {
        var willOpen = wicketPanel.classList.contains('d-none');
        openPanel(extrasPanel, toggleExtrasBtn, false);
        openPanel(wicketPanel, toggleWicketBtn, willOpen);
        if (willOpen) {
          syncDismissalUi();
        }
      });
    }
    if (closeWicketBtn && wicketPanel) {
      closeWicketBtn.addEventListener('click', function () {
        if (dismissalSelect) dismissalSelect.value = '';
        openPanel(wicketPanel, toggleWicketBtn, false);
      });
    }

    // One-tap dismissal type chips
    dismissalButtons.forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (btn.disabled || !dismissalSelect) return;
        dismissalSelect.value = String(btn.getAttribute('data-dismissal-type') || '');
        syncDismissalUi();
      });
    });

    if (dismissalSelect) {
      dismissalSelect.addEventListener('change', syncDismissalUi);
    }
    if (customExtraSel) {
      customExtraSel.addEventListener('change', function () {
        if (extraInput) extraInput.value = customExtraSel.value || 'none';
        syncDismissalUi();
      });
    }

    // Form submit (Confirm Wicket)
    form.addEventListener('submit', function (e) {
      applyWicketFormInputs();

      if (wicketPanel && !wicketPanel.classList.contains('d-none') && dismissalSelect && !dismissalSelect.value) {
        e.preventDefault();
        showConsoleAlert('Select a dismissal type before confirming the wicket.', 'warning');
        return;
      }

      if (apiBallUrl && window.HKOfflineScoring && matchUuid && inningsUuid) {
        e.preventDefault();
        submitDelivery();
        return;
      }
      if (idemInput && !idemInput.value) {
        idemInput.value = generateKey();
      }
    });

    // One-tap Swap Strike
    if (swapStrikeBtn) {
      swapStrikeBtn.addEventListener('click', function () {
        var nextStriker = Number(swapStrikeBtn.getAttribute('data-striker-id') || 0);
        var nextNonStriker = Number(swapStrikeBtn.getAttribute('data-non-striker-id') || 0);
        if (nextStriker > 0 && nextNonStriker > 0) {
          updatePlayers({
            striker_player_id: nextStriker,
            non_striker_player_id: nextNonStriker
          });
        }
      });
    }

    // One-tap Bowler Rotation
    bowlerButtons.forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (btn.disabled) return;
        var nextBowler = Number(btn.getAttribute('data-rotate-bowler') || 0);
        if (!nextBowler) return;
        if (nextBowler === bowlerId) {
          showConsoleAlert('This bowler is already active.', 'info');
          return;
        }
        updatePlayers({ bowler_player_id: nextBowler });
      });
    });

    // Scroll/focus Bowler panel from End-of-Over alert
    if (focusBowlerBtn && bowlerPanel) {
      focusBowlerBtn.addEventListener('click', function () {
        bowlerPanel.scrollIntoView({ behavior: 'smooth', block: 'center' });
        var firstEligible = bowlerPanel.querySelector('[data-rotate-bowler]:not([disabled]):not(.is-active)');
        if (firstEligible && typeof firstEligible.focus === 'function') {
          firstEligible.focus();
        }
      });
    }

    // Desktop keyboard shortcuts (ignored inside text fields / selects / modifier chords)
    document.addEventListener('keydown', function (e) {
      if (e.ctrlKey || e.metaKey || e.altKey || submitting) return;
      var tag = e.target && e.target.tagName ? String(e.target.tagName).toUpperCase() : '';
      if (tag === 'INPUT' || tag === 'SELECT' || tag === 'TEXTAREA' || (e.target && e.target.isContentEditable)) {
        return;
      }
      var k = String(e.key || '').toLowerCase();
      if (k === 'escape') {
        openPanel(extrasPanel, toggleExtrasBtn, false);
        openPanel(wicketPanel, toggleWicketBtn, false);
        return;
      }
      if (['0', '1', '2', '3', '4', '6'].indexOf(k) !== -1) {
        var runBtn = form.querySelector('[data-shortcut="' + k + '"]');
        if (runBtn) {
          e.preventDefault();
          runBtn.click();
        }
        return;
      }
      if (k === 'e' && toggleExtrasBtn) {
        e.preventDefault();
        toggleExtrasBtn.click();
        return;
      }
      if (k === 'w' && toggleWicketBtn) {
        e.preventDefault();
        toggleWicketBtn.click();
        return;
      }
      if (k === 's' && swapStrikeBtn) {
        e.preventDefault();
        swapStrikeBtn.click();
        return;
      }
      if (k === 'b' && bowlerPanel) {
        e.preventDefault();
        bowlerPanel.scrollIntoView({ behavior: 'smooth', block: 'center' });
        var firstBowler = bowlerPanel.querySelector('[data-rotate-bowler]:not([disabled]):not(.is-active)');
        if (firstBowler && typeof firstBowler.focus === 'function') {
          firstBowler.focus();
        }
      }
    });

    // Initialize wicket UI state cleanly on load
    syncDismissalUi();
  });
})();
