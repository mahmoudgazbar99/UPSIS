/* Live staff notifications for Mac bureau menu bar + toast stack. */
(function () {
  'use strict';

  var root = document.querySelector('[data-staff-notify]');
  if (!root) return;

  var toggle = root.querySelector('[data-staff-notify-toggle]');
  var dot = root.querySelector('[data-staff-notify-dot]');
  var countEl = root.querySelector('[data-staff-notify-count]');
  var stamp = '';
  var lastTotal = -1;
  var toastHost = null;
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function ensureToastHost() {
    if (toastHost) return toastHost;
    toastHost = document.createElement('div');
    toastHost.className = 'macos-notify-toasts';
    toastHost.setAttribute('data-staff-notify-toasts', '');
    toastHost.setAttribute('aria-live', 'polite');
    document.body.appendChild(toastHost);
    return toastHost;
  }

  function setHidden(node, hidden) {
    if (!node) return;
    if (hidden) node.setAttribute('hidden', '');
    else node.removeAttribute('hidden');
  }

  function formatCount(count) {
    var n = Number(count) || 0;
    return n > 99 ? '99+' : String(n);
  }

  function paintBadge(key, count, labelText) {
    var badge = root.querySelector('[data-staff-notify-badge="' + key + '"]');
    var label = root.querySelector('[data-staff-notify-label="' + key + '"]');
    var n = Number(count) || 0;
    if (badge) {
      badge.textContent = formatCount(n);
      setHidden(badge, n < 1);
    }
    if (label) label.textContent = labelText;
  }

  function paintSidebar(hrefPrefix, count) {
    var item = document.querySelector('.dashboard-menu-item[href^="' + hrefPrefix + '"]');
    if (!item) return;
    var row = item.querySelector('.dashboard-menu-title-row') || item.querySelector('.dashboard-menu-copy strong');
    if (!row) return;
    var badge = row.querySelector('.dashboard-alert-count');
    var n = Number(count) || 0;
    if (n > 0) {
      item.setAttribute('data-alert-count', String(n));
      if (!badge) {
        badge = document.createElement('span');
        badge.className = 'dashboard-alert-count';
        row.appendChild(badge);
      }
      badge.setAttribute('aria-label', String(n) + ' en attente');
      badge.textContent = String(n);
    } else {
      item.removeAttribute('data-alert-count');
      if (badge) badge.remove();
    }
  }

  function paintTotal(total) {
    var n = Number(total) || 0;
    setHidden(dot, n < 1);
    if (countEl) {
      countEl.textContent = formatCount(n);
      setHidden(countEl, n < 1);
    }
    if (toggle) {
      toggle.setAttribute(
        'aria-label',
        n < 1 ? 'Notifications, aucune alerte' : 'Notifications, ' + n + ' alerte' + (n > 1 ? 's' : '')
      );
      toggle.classList.toggle('has-alerts', n > 0);
    }
  }

  function pushToast(note) {
    if (!note || !note.title) return;
    if (!document.body.classList.contains('theme-clarity')) return;
    var host = ensureToastHost();
    var card = document.createElement('button');
    card.type = 'button';
    card.className = 'macos-notify-toast';
    card.innerHTML =
      '<span class="macos-notify-toast-icon" aria-hidden="true">' +
      '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M6 9a6 6 0 1 1 12 0c0 7 3 7 3 9H3c0-2 3-2 3-9"/><path d="M10 20a2 2 0 0 0 4 0"/></svg>' +
      '</span>' +
      '<span class="macos-notify-toast-copy"><strong></strong><small></small></span>';
    card.querySelector('strong').textContent = String(note.title);
    card.querySelector('small').textContent = String(note.body || '');
    if (note.link) {
      card.addEventListener('click', function () {
        var frame = document.querySelector('iframe[name="dashboard-content"]');
        if (frame) {
          frame.src = note.link;
        } else {
          window.location.assign(String(note.link).replace('?embed=1', '').replace('&embed=1', ''));
        }
        card.remove();
      });
    }
    host.appendChild(card);
    requestAnimationFrame(function () {
      card.classList.add('is-in');
    });
    window.setTimeout(function () {
      card.classList.remove('is-in');
      card.classList.add('is-out');
      window.setTimeout(function () {
        if (card.parentNode) card.parentNode.removeChild(card);
      }, reduce ? 0 : 320);
    }, 5200);
  }

  function apply(data, announce) {
    if (!data) return;
    var presence = Number((data.presence && data.presence.count) || 0);
    var students = Number((data.students && data.students.count) || 0);
    var elimination = Number((data.elimination && data.elimination.count) || 0);
    var total = Number(data.total);
    if (!Number.isFinite(total)) total = presence + students + elimination;

    paintTotal(total);
    paintBadge(
      'presence',
      presence,
      presence > 0 ? (presence + ' en attente') : 'Aucune en attente'
    );
    paintBadge(
      'students',
      students,
      students > 0 ? (students + ' en attente') : 'Aucune en attente'
    );
    paintBadge(
      'elimination',
      elimination,
      elimination > 0
        ? (elimination + ' alerte' + (elimination > 1 ? 's' : ''))
        : 'Aucune alerte'
    );

    paintSidebar('demandes_presence.php', presence);
    paintSidebar('demandes_etudiants.php', students);
    paintSidebar('alertes_elimination.php', elimination);

    if (announce && stamp && String(data.stamp || '') !== stamp && total >= lastTotal) {
      if (data.presence && data.presence.latest && presence > 0) {
        pushToast(data.presence.latest);
      } else if (data.students && data.students.latest && students > 0) {
        pushToast(data.students.latest);
      } else if (data.elimination && data.elimination.latest && elimination > 0) {
        pushToast(data.elimination.latest);
      }
    }

    stamp = String(data.stamp || '');
    lastTotal = total;

    try {
      window.dispatchEvent(new CustomEvent('staff-notify:update', { detail: data }));
    } catch (error) {}
  }

  function tick() {
    fetch('staff_notify_live.php', { credentials: 'same-origin', cache: 'no-store' })
      .then(function (response) { return response.ok ? response.json() : null; })
      .then(function (data) {
        if (!data) return;
        apply(data, true);
      })
      .catch(function () {});
  }

  apply({
    total: Number((countEl && countEl.textContent) || 0) || 0,
    stamp: '',
    presence: { count: Number((root.querySelector('[data-staff-notify-badge="presence"]') || {}).textContent) || 0 },
    students: { count: Number((root.querySelector('[data-staff-notify-badge="students"]') || {}).textContent) || 0 },
    elimination: { count: Number((root.querySelector('[data-staff-notify-badge="elimination"]') || {}).textContent) || 0 }
  }, false);

  tick();
  setInterval(tick, 2000);
})();
