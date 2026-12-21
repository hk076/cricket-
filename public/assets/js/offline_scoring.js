/* Phase 11 — IndexedDB Offline Scoring Queue Manager (HK COMPUTERS)
 * Strictly DOM-safe (zero innerHTML, outerHTML, document.write, eval, alert, or open).
 * Security:
 *  - NEVER stores passwords, session cookies, or CSRF tokens in IndexedDB.
 *  - CSRF token is always read live from <meta name="csrf-token"> at sync time.
 *  - Sequential halt-on-conflict sync: never silently merges conflicting scorer state.
 */
(function () {
  'use strict';

  var DB_NAME = 'hk_cricket_offline_v1';
  var DB_VERSION = 1;
  var STORE_NAME = 'scoring_queue';

  var dbPromise = null;
  var syncing = false;
  var currentContext = {
    matchUuid: '',
    inningsUuid: '',
    stateVersion: 0,
    syncUrl: '',
    ballUrl: ''
  };

  function generateUuid() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
      return 'evt_' + window.crypto.randomUUID();
    }
    return 'evt_' + Date.now() + '_' + Math.random().toString(36).slice(2, 11);
  }

  function getCsrfToken() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? String(meta.getAttribute('content') || '') : '';
  }

  function getMatchInningsKey(matchUuid, inningsUuid) {
    return String(matchUuid || '') + '::' + String(inningsUuid || '');
  }

  function isIndexedDbSupported() {
    return typeof window !== 'undefined' && 'indexedDB' in window && window.indexedDB !== null;
  }

  function openDb() {
    if (!isIndexedDbSupported()) {
      return Promise.reject(new Error('IndexedDB is not supported in this browser.'));
    }
    if (dbPromise) return dbPromise;

    dbPromise = new Promise(function (resolve, reject) {
      var req = window.indexedDB.open(DB_NAME, DB_VERSION);
      req.onupgradeneeded = function (event) {
        var db = event.target.result;
        if (!db.objectStoreNames.contains(STORE_NAME)) {
          var store = db.createObjectStore(STORE_NAME, { keyPath: 'event_uuid' });
          store.createIndex('by_match_innings', 'match_innings_key', { unique: false });
          store.createIndex('by_client_seq', 'client_seq', { unique: false });
          store.createIndex('by_status', 'status', { unique: false });
        }
      };
      req.onsuccess = function () {
        resolve(req.result);
      };
      req.onerror = function () {
        dbPromise = null;
        reject(req.error || new Error('Failed to open offline scoring database.'));
      };
    });
    return dbPromise;
  }

  function txPromise(mode, fn) {
    return openDb().then(function (db) {
      return new Promise(function (resolve, reject) {
        var tx = db.transaction(STORE_NAME, mode);
        var store = tx.objectStore(STORE_NAME);
        var result;
        try {
          result = fn(store);
        } catch (err) {
          reject(err);
          return;
        }
        tx.oncomplete = function () {
          resolve(result && result.result !== undefined ? result.result : result);
        };
        tx.onerror = function () {
          reject(tx.error || new Error('IndexedDB transaction failed.'));
        };
        tx.onabort = function () {
          reject(tx.error || new Error('IndexedDB transaction aborted.'));
        };
      });
    });
  }

  function listForMatch(matchUuid, inningsUuid) {
    var key = getMatchInningsKey(matchUuid, inningsUuid);
    if (!isIndexedDbSupported()) {
      return Promise.resolve([]);
    }
    return openDb().then(function (db) {
      return new Promise(function (resolve, reject) {
        var tx = db.transaction(STORE_NAME, 'readonly');
        var idx = tx.objectStore(STORE_NAME).index('by_match_innings');
        var req = idx.getAll(key);
        req.onsuccess = function () {
          var rows = Array.isArray(req.result) ? req.result : [];
          rows.sort(function (a, b) {
            if ((a.client_seq || 0) !== (b.client_seq || 0)) {
              return (a.client_seq || 0) - (b.client_seq || 0);
            }
            if ((a.created_at_ms || 0) !== (b.created_at_ms || 0)) {
              return (a.created_at_ms || 0) - (b.created_at_ms || 0);
            }
            return String(a.event_uuid || '').localeCompare(String(b.event_uuid || ''));
          });
          resolve(rows);
        };
        req.onerror = function () {
          reject(req.error || new Error('Could not read offline queue.'));
        };
      });
    });
  }

  function nextClientSeq(matchUuid, inningsUuid) {
    return listForMatch(matchUuid, inningsUuid).then(function (rows) {
      var maxSeq = 0;
      rows.forEach(function (r) {
        var s = Number(r.client_seq || 0);
        if (s > maxSeq) maxSeq = s;
      });
      return maxSeq + 1;
    });
  }

  function sanitizeDeliveryFields(raw) {
    var out = {
      extra_type: String(raw.extra_type || 'none'),
      runs_batter: Number(raw.runs_batter || 0),
      runs_extra: Number(raw.runs_extra || 0),
      runs_penalty: Number(raw.runs_penalty || 0),
      is_boundary: Number(raw.is_boundary || 0) ? 1 : 0,
      dismissal_type: String(raw.dismissal_type || ''),
      dismissed_player_id: raw.dismissed_player_id ? Number(raw.dismissed_player_id) : null,
      incoming_batter_player_id: raw.incoming_batter_player_id ? Number(raw.incoming_batter_player_id) : null,
      fielder_player_id: raw.fielder_player_id ? Number(raw.fielder_player_id) : null
    };
    if (raw.striker_player_id) out.striker_player_id = Number(raw.striker_player_id);
    if (raw.non_striker_player_id) out.non_striker_player_id = Number(raw.non_striker_player_id);
    if (raw.bowler_player_id) out.bowler_player_id = Number(raw.bowler_player_id);
    return out;
  }

  function describeDelivery(ev) {
    if (ev.dismissal_type) {
      return 'W (' + String(ev.dismissal_type).replace(/_/g, ' ') + ')';
    }
    if (ev.extra_type === 'wide') {
      return 'WD' + (ev.runs_extra > 0 ? '+' + ev.runs_extra : '');
    }
    if (ev.extra_type === 'no_ball') {
      return 'NB' + (ev.runs_batter > 0 ? '+' + ev.runs_batter : '');
    }
    if (ev.extra_type === 'bye') {
      return String(ev.runs_extra || 0) + 'B';
    }
    if (ev.extra_type === 'leg_bye') {
      return String(ev.runs_extra || 0) + 'LB';
    }
    if (ev.extra_type === 'penalty') {
      return '+' + String(ev.runs_penalty || 0) + 'P';
    }
    return ev.runs_batter === 0 ? 'DOT' : String(ev.runs_batter);
  }

  function enqueue(matchUuid, inningsUuid, deliveryPayload, expectedStateVersion) {
    var mUuid = String(matchUuid || currentContext.matchUuid || '');
    var iUuid = String(inningsUuid || currentContext.inningsUuid || '');
    if (!mUuid || !iUuid) {
      return Promise.reject(new Error('Missing match or innings context for offline queue.'));
    }

    var safeDelivery = sanitizeDeliveryFields(deliveryPayload || {});
    var eventUuid = deliveryPayload && deliveryPayload.event_uuid
      ? String(deliveryPayload.event_uuid)
      : generateUuid();

    return nextClientSeq(mUuid, iUuid).then(function (seq) {
      var record = {
        event_uuid: eventUuid,
        match_uuid: mUuid,
        innings_uuid: iUuid,
        match_innings_key: getMatchInningsKey(mUuid, iUuid),
        client_seq: seq,
        expected_state_version: Number(
          expectedStateVersion !== undefined && expectedStateVersion !== null
            ? expectedStateVersion
            : currentContext.stateVersion || 0
        ),
        extra_type: safeDelivery.extra_type,
        runs_batter: safeDelivery.runs_batter,
        runs_extra: safeDelivery.runs_extra,
        runs_penalty: safeDelivery.runs_penalty,
        is_boundary: safeDelivery.is_boundary,
        dismissal_type: safeDelivery.dismissal_type,
        dismissed_player_id: safeDelivery.dismissed_player_id,
        incoming_batter_player_id: safeDelivery.incoming_batter_player_id,
        fielder_player_id: safeDelivery.fielder_player_id,
        status: 'pending',
        error_message: '',
        created_at_ms: Date.now()
      };

      return txPromise('readwrite', function (store) {
        return store.put(record);
      }).then(function () {
        return updateStatusBar('Saved offline (#' + seq + ' ' + describeDelivery(record) + '). Will sync when online.', 'warning');
      }).then(function () {
        return record;
      });
    });
  }

  function putRecord(record) {
    return txPromise('readwrite', function (store) {
      return store.put(record);
    });
  }

  function discardEvent(eventUuid) {
    return txPromise('readwrite', function (store) {
      return store.delete(String(eventUuid));
    }).then(function () {
      return updateStatusBar('Queued delivery removed. Refresh state before continuing.', 'info');
    });
  }

  function clearSynced(matchUuid, inningsUuid) {
    var mUuid = String(matchUuid || currentContext.matchUuid || '');
    var iUuid = String(inningsUuid || currentContext.inningsUuid || '');
    return listForMatch(mUuid, iUuid).then(function (rows) {
      var synced = rows.filter(function (r) { return r.status === 'synced'; });
      if (!synced.length) return 0;
      return txPromise('readwrite', function (store) {
        synced.forEach(function (r) { store.delete(r.event_uuid); });
      }).then(function () {
        return updateStatusBar();
      }).then(function () {
        return synced.length;
      });
    });
  }

  function syncNow(matchUuid, inningsUuid, options) {
    if (syncing) {
      return Promise.resolve({ ok: false, message: 'Sync already in progress.' });
    }
    var mUuid = String(matchUuid || currentContext.matchUuid || '');
    var iUuid = String(inningsUuid || currentContext.inningsUuid || '');
    var opts = options || {};
    if (!mUuid || !iUuid) {
      return Promise.resolve({ ok: false, message: 'Missing match context.' });
    }
    if (!navigator.onLine) {
      return updateStatusBar('Offline — queued deliveries are preserved safely in IndexedDB.', 'warning')
        .then(function () { return { ok: false, message: 'Still offline.' }; });
    }

    return listForMatch(mUuid, iUuid).then(function (rows) {
      var unsynced = rows.filter(function (r) {
        return r.status === 'pending' || r.status === 'error' || r.status === 'conflict';
      });
      if (!unsynced.length) {
        return updateStatusBar('All deliveries are synchronized.', 'success')
          .then(function () { return { ok: true, synced: 0 }; });
      }

      if (opts.auto && unsynced[0].status === 'conflict') {
        return updateStatusBar('Sync paused — resolve the scoring conflict before syncing.', 'danger')
          .then(function () { return { ok: false, halted: true }; });
      }

      var csrfToken = getCsrfToken();
      if (!csrfToken) {
        return updateStatusBar('Session security token missing. Refresh the page and sign in to sync.', 'danger')
          .then(function () { return { ok: false, message: 'Missing CSRF token.' }; });
      }

      syncing = true;
      var syncUrl = currentContext.syncUrl || ('/api/v1/scoring/' + encodeURIComponent(mUuid) + '/sync');

      var payloadEvents = unsynced.slice(0, 100).map(function (ev) {
        return {
          event_uuid: ev.event_uuid,
          client_seq: ev.client_seq,
          created_at_ms: ev.created_at_ms,
          expected_state_version: ev.expected_state_version,
          extra_type: ev.extra_type,
          runs_batter: ev.runs_batter,
          runs_extra: ev.runs_extra,
          runs_penalty: ev.runs_penalty,
          is_boundary: ev.is_boundary,
          dismissal_type: ev.dismissal_type || '',
          dismissed_player_id: ev.dismissed_player_id,
          incoming_batter_player_id: ev.incoming_batter_player_id,
          fielder_player_id: ev.fielder_player_id
        };
      });

      return updateStatusBar('Synchronizing ' + payloadEvents.length + ' offline delivery(s)…', 'info')
        .then(function () {
          return fetch(syncUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
              'Content-Type': 'application/json',
              'Accept': 'application/json',
              'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify({
              innings_uuid: iUuid,
              events: payloadEvents
            })
          });
        })
        .then(function (res) {
          return res.json().catch(function () {
            return { ok: false, message: 'Invalid server response (' + res.status + ').' };
          }).then(function (data) {
            return { status: res.status, data: data || {} };
          });
        })
        .then(function (resp) {
          var envelope = resp.data || {};
          var data = (envelope.data && typeof envelope.data === 'object') ? envelope.data : envelope;
          var okFlag = data.ok !== undefined ? Boolean(data.ok) : Boolean(envelope.success);
          var msgText = String(data.message || envelope.message || 'Sync completed.');
          var syncedSet = new Set(Array.isArray(data.synced_event_uuids) ? data.synced_event_uuids : []);
          var dupSet = new Set(Array.isArray(data.duplicate_event_uuids) ? data.duplicate_event_uuids : []);
          var failedUuid = data.failed_event_uuid ? String(data.failed_event_uuid) : '';
          var isConflict = resp.status === 409 || Boolean(data.halted_on_conflict);
          var updates = [];

          unsynced.forEach(function (ev) {
            if (syncedSet.has(ev.event_uuid) || dupSet.has(ev.event_uuid)) {
              ev.status = 'synced';
              ev.error_message = '';
              updates.push(putRecord(ev));
            } else if (failedUuid && ev.event_uuid === failedUuid) {
              ev.status = isConflict ? 'conflict' : 'error';
              ev.error_message = String(data.failed_reason || msgText || 'Rejected by server.');
              updates.push(putRecord(ev));
            }
          });

          if (typeof data.server_state_version === 'number') {
            currentContext.stateVersion = data.server_state_version;
            var verInput = document.querySelector('#hkScoringForm input[name="expected_state_version"]');
            if (verInput) verInput.value = String(data.server_state_version);
          }

          return Promise.all(updates).then(function () {
            if (resp.status === 401 || resp.status === 403) {
              return updateStatusBar('Authentication required to sync queued balls. Sign in again and retry.', 'danger')
                .then(function () { return { ok: false, status: resp.status }; });
            }
            if (!okFlag) {
              return updateStatusBar(
                (isConflict ? 'CONFLICT: ' : 'SYNC ERROR: ') + msgText,
                'danger'
              ).then(function () { return { ok: false, status: resp.status, halted: isConflict }; });
            }
            return clearSynced(mUuid, iUuid).then(function () {
              return updateStatusBar(msgText, 'success');
            }).then(function () {
              if (!opts.noReload && (syncedSet.size > 0 || dupSet.size > 0)) {
                window.location.reload();
              }
              return { ok: true, synced: syncedSet.size, duplicates: dupSet.size };
            });
          });
        })
        .catch(function () {
          return updateStatusBar('Network unavailable — deliveries remain safely queued locally.', 'warning')
            .then(function () { return { ok: false, networkError: true }; });
        })
        .finally(function () {
          syncing = false;
        });
    });
  }

  function clearNode(node) {
    while (node.firstChild) {
      node.removeChild(node.firstChild);
    }
  }

  function makeEl(tag, className, text) {
    var el = document.createElement(tag);
    if (className) el.className = className;
    if (text !== undefined && text !== null) el.textContent = String(text);
    return el;
  }

  function updateStatusBar(flashMessage, flashTone) {
    var container = document.getElementById('hkOfflineQueueBar');
    if (!container) return Promise.resolve();

    return listForMatch(currentContext.matchUuid, currentContext.inningsUuid).then(function (rows) {
      var pending = rows.filter(function (r) { return r.status !== 'synced'; });
      var conflict = pending.find(function (r) { return r.status === 'conflict'; });
      var errored = pending.find(function (r) { return r.status === 'error'; });

      clearNode(container);

      var card = makeEl('div', 'hk-card p-2 px-3 mb-3 hk-offline-queue-card');
      var topRow = makeEl('div', 'd-flex flex-wrap align-items-center justify-content-between gap-2');

      var left = makeEl('div', 'd-flex flex-wrap align-items-center gap-2');
      var connBadge = makeEl(
        'span',
        'hk-conn-badge ' + (navigator.onLine ? 'hk-conn-online' : 'hk-conn-offline'),
        navigator.onLine ? 'ONLINE' : 'OFFLINE'
      );
      left.appendChild(connBadge);

      var countBadge = makeEl(
        'span',
        'small fw-semibold ' + (pending.length ? 'text-warning-emphasis' : 'text-muted'),
        pending.length ? (pending.length + ' pending offline delivery(s)') : 'Queue synced'
      );
      left.appendChild(countBadge);
      topRow.appendChild(left);

      var actions = makeEl('div', 'd-flex flex-wrap align-items-center gap-2');
      if (pending.length > 0) {
        var syncBtn = makeEl('button', 'btn hk-btn-primary btn-sm', 'Sync Now');
        syncBtn.type = 'button';
        syncBtn.disabled = syncing || !navigator.onLine;
        syncBtn.addEventListener('click', function () {
          syncNow(currentContext.matchUuid, currentContext.inningsUuid);
        });
        actions.appendChild(syncBtn);
      }
      topRow.appendChild(actions);
      card.appendChild(topRow);

      if (flashMessage) {
        var toneClass = flashTone === 'danger'
          ? 'text-danger'
          : (flashTone === 'warning' ? 'text-warning-emphasis' : (flashTone === 'success' ? 'text-success' : 'text-muted'));
        card.appendChild(makeEl('div', 'small mt-1 ' + toneClass, flashMessage));
      }

      if (pending.length > 0) {
        var chips = makeEl('div', 'd-flex flex-wrap gap-1 mt-2');
        pending.forEach(function (ev) {
          var cls = 'hk-queue-chip';
          if (ev.status === 'conflict') cls += ' hk-queue-chip-conflict';
          else if (ev.status === 'error') cls += ' hk-queue-chip-error';
          var chip = makeEl('span', cls, '#' + ev.client_seq + ' ' + describeDelivery(ev));
          chip.title = 'ID: ' + ev.event_uuid + ' · Status: ' + ev.status;
          chips.appendChild(chip);
        });
        card.appendChild(chips);
      }

      var issue = conflict || errored;
      if (issue) {
        var alertBox = makeEl('div', 'hk-conflict-box mt-2 p-2 rounded-2');
        alertBox.appendChild(makeEl(
          'div',
          'small fw-bold text-danger',
          issue.status === 'conflict'
            ? 'Server Conflict — Automatic Merge Blocked'
            : 'Delivery Rejected by Server'
        ));
        alertBox.appendChild(makeEl(
          'div',
          'small text-dark mt-1',
          'Event #' + issue.client_seq + ' (' + describeDelivery(issue) + '): ' + (issue.error_message || 'State mismatch.')
        ));
        var btnRow = makeEl('div', 'd-flex flex-wrap gap-2 mt-2');
        var refreshBtn = makeEl('button', 'btn btn-outline-secondary btn-sm', 'Refresh Authoritative State');
        refreshBtn.type = 'button';
        refreshBtn.addEventListener('click', function () {
          window.location.reload();
        });
        btnRow.appendChild(refreshBtn);

        var discardBtn = makeEl('button', 'btn btn-outline-danger btn-sm', 'Discard #' + issue.client_seq);
        discardBtn.type = 'button';
        discardBtn.addEventListener('click', function () {
          discardEvent(issue.event_uuid);
        });
        btnRow.appendChild(discardBtn);
        alertBox.appendChild(btnRow);
        card.appendChild(alertBox);
      }

      container.appendChild(card);
    }).catch(function () {
      clearNode(container);
      container.appendChild(makeEl('div', 'small text-muted mb-2', 'Offline queue unavailable in this browser mode.'));
    });
  }

  function initContextFromForm() {
    var form = document.getElementById('hkScoringForm');
    if (!form) return;
    currentContext.matchUuid = String(form.getAttribute('data-match-uuid') || '');
    currentContext.inningsUuid = String(form.getAttribute('data-innings-uuid') || '');
    currentContext.stateVersion = Number(form.getAttribute('data-state-version') || 0);
    currentContext.syncUrl = String(form.getAttribute('data-api-sync-url') || '');
    currentContext.ballUrl = String(form.getAttribute('data-api-ball-url') || '');

    updateStatusBar();

    window.addEventListener('online', function () {
      updateStatusBar('Back online — checking queued deliveries…', 'info').then(function () {
        syncNow(currentContext.matchUuid, currentContext.inningsUuid, { auto: true });
      });
    });

    window.addEventListener('offline', function () {
      updateStatusBar('Connection lost — new deliveries will be saved offline in IndexedDB.', 'warning');
    });
  }

  document.addEventListener('DOMContentLoaded', initContextFromForm);

  window.HKOfflineScoring = {
    enqueue: enqueue,
    listForMatch: listForMatch,
    syncNow: syncNow,
    discardEvent: discardEvent,
    clearSynced: clearSynced,
    updateStatusBar: updateStatusBar,
    generateUuid: generateUuid
  };
})();
