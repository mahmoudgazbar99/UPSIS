(function () {
  'use strict';

  var root = document.querySelector('[data-student-timetable]');
  if (!root) return;

  var days = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];
  var colors = [
    { name: 'Sauge', value: '#66a887' },
    { name: 'Bleu', value: '#6f9fc0' },
    { name: 'Lavande', value: '#9588c3' },
    { name: 'Ocre', value: '#b8945f' },
    { name: 'Canard', value: '#5d9f9a' },
    { name: 'Rose', value: '#ad83a0' },
    { name: 'Olive', value: '#899d62' },
    { name: 'Lilas', value: '#9b83b9' }
  ];
  var slots;
  try {
    slots = JSON.parse(root.getAttribute('data-slots') || '[]');
  } catch (error) {
    slots = [];
  }
  if (!Array.isArray(slots) || !slots.length) return;

  var $ = function (selector) { return root.querySelector(selector); };
  var emptyEl = $('[data-schedule-empty]');
  var editorEl = $('[data-schedule-editor]');
  var statusEl = $('[data-schedule-status]');
  var gridWrap = $('[data-grid-wrap]');
  var gridEl = $('[data-schedule-grid]');
  var titleEl = $('[data-schedule-title]');
  var metaEl = $('[data-schedule-meta]');
  var saveStateEl = $('[data-save-state]');
  var warningEl = $('[data-overlap-warning]');
  var importPanel = $('[data-import-panel]');
  var importList = $('[data-import-list]');
  var importCaption = $('[data-import-caption]');
  var importOptions = $('[data-import-options]');
  var importConfirm = $('[data-import-confirm]');
  var subjectList = $('[data-subject-options]');
  var detailsDialog = $('[data-session-details]');
  var editorDialog = $('[data-session-editor]');
  var metaDialog = $('[data-schedule-meta-dialog]');
  var form = $('[data-session-form]');
  var metaForm = $('[data-schedule-meta-form]');
  var snackbar = $('[data-schedule-snackbar]');
  var snackMessage = $('[data-snackbar-message]');
  var undoButton = $('[data-undo-delete]');
  var tip = $('[data-schedule-tip]');
  var tipKey = 'student-timetable-tip:' + (root.getAttribute('data-student-id') || 'student');
  var currentSessionId = '';
  var pendingPulseIds = Object.create(null);
  var pulseAfterSave = Object.create(null);
  var pendingDelete = null;
  var deleteRollback = [];
  var pendingDeleteTimer = 0;
  var saveTimer = 0;
  var saveRevision = 0;
  var saving = false;
  var saveAgain = false;
  var resetting = false;
  var importSource = null;
  var importMode = 'initial';
  var schedule = null;
  var daysByJavascriptIndex = { 1: 'Lundi', 2: 'Mardi', 3: 'Mercredi', 4: 'Jeudi', 5: 'Vendredi', 6: 'Samedi' };

  try {
    var initialEl = $('[data-schedule-initial]');
    schedule = initialEl && initialEl.textContent.trim() && initialEl.textContent.trim() !== 'null'
      ? cleanSchedule(JSON.parse(initialEl.textContent))
      : null;
  } catch (error) {
    schedule = null;
  }
  var loadedSavedSchedule = schedule !== null;

  function emptySchedule() {
    return { schemaVersion: 1, className: '', groups: [], subjects: [], ignoredImports: [], sessions: [] };
  }

  function cleanSchedule(value) {
    var data = value && typeof value === 'object' ? value : {};
    return {
      schemaVersion: 1,
      className: typeof data.className === 'string' ? data.className : '',
      groups: Array.isArray(data.groups) ? data.groups.filter(function (item) { return typeof item === 'string'; }) : [],
      subjects: Array.isArray(data.subjects) ? data.subjects.filter(function (item) { return item && typeof item.name === 'string'; }) : [],
      ignoredImports: Array.isArray(data.ignoredImports) ? data.ignoredImports.filter(function (item) { return typeof item === 'string'; }) : [],
      sessions: Array.isArray(data.sessions) ? data.sessions.map(cleanSession).filter(Boolean) : []
    };
  }

  function cleanSession(value) {
    if (!value || typeof value !== 'object') return null;
    var start = Number(value.startSlot);
    var end = Number(value.endSlot);
    if (!Number.isInteger(start) || !Number.isInteger(end) || start < 0 || end <= start || end > slots.length) return null;
    return {
      id: String(value.id || ''),
      subject: String(value.subject || ''),
      code: String(value.code || ''),
      type: ['Cours', 'TD', 'TP'].indexOf(value.type) >= 0 ? value.type : 'Cours',
      day: days.indexOf(value.day) >= 0 ? value.day : 'Lundi',
      startSlot: start,
      endSlot: end,
      customStartTime: String(value.customStartTime || ''),
      customEndTime: String(value.customEndTime || ''),
      placeType: ['Amphi', 'Salle', 'Labo', 'Autre'].indexOf(value.placeType) >= 0 ? value.placeType : 'Autre',
      placeName: String(value.placeName || ''),
      teacher: String(value.teacher || ''),
      group: String(value.group || ''),
      weeks: 'ALL',
      color: Math.max(0, Math.min(colors.length - 1, Number(value.color) || 0)),
      source: value.source === 'import' ? 'import' : 'manual',
      externalId: String(value.externalId || ''),
      editedByStudent: value.editedByStudent === true
    };
  }

  function copy(value) {
    return JSON.parse(JSON.stringify(value));
  }

  function node(tag, className, text) {
    var element = document.createElement(tag);
    if (className) element.className = className;
    if (text !== undefined) element.textContent = String(text);
    return element;
  }

  function minutes(time) {
    var match = /^(\d{2}):(\d{2})$/.exec(String(time || ''));
    return match ? Number(match[1]) * 60 + Number(match[2]) : null;
  }

  function slotRange(session) {
    if (session.customStartTime && session.customEndTime) {
      var start = minutes(session.customStartTime);
      var end = minutes(session.customEndTime);
      var first = null;
      var last = null;
      slots.forEach(function (slot, index) {
        var slotStart = minutes(slot.start);
        var slotEnd = minutes(slot.end);
        if (start !== null && end !== null && start < slotEnd && end > slotStart) {
          if (first === null) first = index;
          last = index;
        }
      });
      if (first !== null) return [first, last + 1];
      var nearest = nearestSlot(session.customStartTime);
      return [nearest, nearest + 1];
    }
    return [session.startSlot, session.endSlot];
  }

  function nearestSlot(time) {
    var timeMinute = minutes(time);
    var best = 0;
    var bestDistance = Infinity;
    slots.forEach(function (slot, index) {
      var start = minutes(slot.start);
      var end = minutes(slot.end);
      var distance = Math.min(Math.abs(timeMinute - start), Math.abs(timeMinute - end));
      if (distance < bestDistance) {
        bestDistance = distance;
        best = index;
      }
    });
    return best;
  }

  function sessionMinutes(session) {
    if (session.customStartTime && session.customEndTime) {
      return [minutes(session.customStartTime), minutes(session.customEndTime)];
    }
    return [minutes(slots[session.startSlot].start), minutes(slots[session.endSlot - 1].end)];
  }

  function timeText(session) {
    var start = session.customStartTime || slots[session.startSlot].start;
    var end = session.customEndTime || slots[session.endSlot - 1].end;
    return start + ' – ' + end;
  }

  function currentDay() {
    return daysByJavascriptIndex[new Date().getDay()] || '';
  }

  function currentSlot() {
    var today = currentDay();
    var now = new Date();
    var nowMinutes = now.getHours() * 60 + now.getMinutes();
    if (!today) return -1;
    for (var index = 0; index < slots.length; index += 1) {
      if (nowMinutes >= minutes(slots[index].start) && nowMinutes < minutes(slots[index].end)) return index;
    }
    return -1;
  }

  function setStatus(message, isError, actions) {
    statusEl.textContent = message || '';
    statusEl.classList.toggle('is-error', Boolean(isError));
    var oldActions = statusEl.querySelector('.student-timetable-status-actions');
    if (oldActions) oldActions.remove();
    if (!actions || !actions.length) return;
    var wrapper = node('span', 'student-timetable-status-actions');
    actions.forEach(function (item) {
      var button = node('button', 'student-timetable-secondary', item.label);
      button.type = 'button';
      button.addEventListener('click', item.onClick);
      wrapper.appendChild(button);
    });
    statusEl.appendChild(wrapper);
  }

  function setSaveState(message, isError) {
    saveStateEl.textContent = message;
    saveStateEl.classList.toggle('is-error', Boolean(isError));
  }

  function formatSession(session) {
    return session.subject + ', ' + session.type + ', ' + session.day + ' ' + timeText(session);
  }

  function actualConflicts(sessions) {
    var conflicts = [];
    var ids = Object.create(null);
    days.forEach(function (day) {
      var todaySessions = sessions.filter(function (session) { return session.day === day; });
      for (var i = 0; i < todaySessions.length; i += 1) {
        for (var j = i + 1; j < todaySessions.length; j += 1) {
          var first = sessionMinutes(todaySessions[i]);
          var second = sessionMinutes(todaySessions[j]);
          if (first[0] !== null && first[1] !== null && second[0] !== null && second[1] !== null
            && first[0] < second[1] && second[0] < first[1]) {
            conflicts.push([todaySessions[i], todaySessions[j]]);
            ids[todaySessions[i].id] = true;
            ids[todaySessions[j].id] = true;
          }
        }
      }
    });
    return { pairs: conflicts, ids: ids };
  }

  function renderWarnings(conflicts) {
    warningEl.replaceChildren();
    if (!conflicts.pairs.length) {
      warningEl.hidden = true;
      return;
    }
    warningEl.hidden = false;
    warningEl.appendChild(node('strong', '', 'Des séances se chevauchent. Vous pouvez les conserver ou les modifier.'));
    var list = node('ul');
    conflicts.pairs.forEach(function (pair) {
      list.appendChild(node('li', '', formatSession(pair[0]) + ' et ' + formatSession(pair[1])));
    });
    warningEl.appendChild(list);
  }

  function subjectCatalog() {
    if (!schedule) return [];
    var catalog = [];
    var seen = Object.create(null);
    (schedule.subjects || []).concat(schedule.sessions.map(function (session) {
      return { id: '', name: session.subject, code: session.code || '' };
    })).forEach(function (item) {
      var name = String(item.name || '').trim();
      var key = name.toLocaleLowerCase();
      if (!name || seen[key]) return;
      seen[key] = true;
      catalog.push({ id: String(item.id || ''), name: name, code: String(item.code || '') });
    });
    return catalog;
  }

  function renderSubjects() {
    subjectList.replaceChildren();
    subjectCatalog().forEach(function (subject) {
      var option = document.createElement('option');
      option.value = subject.name;
      if (subject.code) option.label = subject.code;
      subjectList.appendChild(option);
    });
  }

  function makeEmptyCell(day, slotIndex, isCurrent) {
    var cell = node('td');
    if (isCurrent) cell.setAttribute('data-current-slot', '');
    var button = node('button', 'student-timetable-cell');
    button.type = 'button';
    button.setAttribute('aria-label', day + ', ' + slots[slotIndex].start + ' à ' + slots[slotIndex].end + ', libre. Ajouter une séance');
    button.setAttribute('data-add-day', day);
    button.setAttribute('data-add-slot', String(slotIndex));
    button.appendChild(node('i', 'bi bi-plus-lg', ''));
    button.querySelector('i').setAttribute('aria-hidden', 'true');
    cell.appendChild(button);
    return cell;
  }

  function makeSessionCell(session, span, conflictIds, isCurrent) {
    var cell = node('td');
    if (span > 1) cell.colSpan = span;
    if (isCurrent) cell.setAttribute('data-current-slot', '');
    var color = colors[session.color] || colors[0];
    var button = node('button', 'student-timetable-session' + (conflictIds[session.id] ? ' is-overlap' : '') + (pendingPulseIds[session.id] ? ' is-saved' : ''));
    button.type = 'button';
    button.style.setProperty('--session-color', color.value);
    button.setAttribute('data-session-id', session.id);
    var parts = [formatSession(session)];
    if (session.placeName) parts.push(session.placeType + ' ' + session.placeName);
    if (span > 1 && session.teacher) parts.push(session.teacher);
    button.setAttribute('aria-label', parts.join('. ') + '. Voir les détails');
    button.appendChild(node('strong', '', session.subject));
    button.appendChild(node('span', 'student-timetable-session-type', session.type));
    if (session.placeName) button.appendChild(node('small', '', session.placeType + ' ' + session.placeName));
    if (span > 1 && session.teacher) button.appendChild(node('small', '', session.teacher));
    cell.appendChild(button);
    return cell;
  }

  function buildLanes(sessions) {
    var lanes = [];
    sessions.slice().sort(function (a, b) {
      var rangeA = slotRange(a);
      var rangeB = slotRange(b);
      return rangeA[0] - rangeB[0] || rangeA[1] - rangeB[1] || a.subject.localeCompare(b.subject, 'fr');
    }).forEach(function (session) {
      var range = slotRange(session);
      var start = Math.max(0, Math.min(slots.length - 1, range[0]));
      var end = Math.max(start + 1, Math.min(slots.length, range[1]));
      var laneIndex = 0;
      while (laneIndex < lanes.length && lanes[laneIndex].end > start) laneIndex += 1;
      if (!lanes[laneIndex]) lanes[laneIndex] = { end: 0, items: [] };
      lanes[laneIndex].end = end;
      lanes[laneIndex].items.push({ session: session, start: start, end: end });
    });
    return lanes.length ? lanes : [{ end: 0, items: [] }];
  }

  function renderGrid() {
    gridEl.replaceChildren();
    var table = node('table', 'student-timetable-table');
    table.setAttribute('aria-label', 'Emploi du temps hebdomadaire');
    var thead = node('thead');
    var headRow = node('tr');
    headRow.appendChild(node('th', '', 'Jour'));
    headRow.firstChild.scope = 'col';
    var today = currentDay();
    var activeSlot = currentSlot();
    slots.forEach(function (slot, index) {
      var heading = node('th', '', slot.start + ' – ' + slot.end);
      heading.scope = 'col';
      if (today && activeSlot === index) heading.setAttribute('data-current-slot', '');
      headRow.appendChild(heading);
    });
    thead.appendChild(headRow);
    table.appendChild(thead);

    var tbody = node('tbody');
    var conflicts = actualConflicts(schedule.sessions);
    var hasSaturday = schedule.sessions.some(function (session) { return session.day === 'Samedi'; });
    days.filter(function (day) { return day !== 'Samedi' || hasSaturday; }).forEach(function (day) {
      var sessions = schedule.sessions.filter(function (session) { return session.day === day; });
      var lanes = buildLanes(sessions);
      lanes.forEach(function (lane, laneIndex) {
        var row = node('tr');
        if (laneIndex === 0) {
          var dayHeading = node('th', 'student-timetable-day');
          dayHeading.scope = 'row';
          dayHeading.rowSpan = lanes.length;
          dayHeading.setAttribute('data-day-name', day);
          if (today === day) dayHeading.setAttribute('data-is-today', '');
          var shortName = node('span', 'student-timetable-day-short', day.slice(0, 3));
          shortName.setAttribute('aria-hidden', 'true');
          var longName = node('span', 'student-timetable-day-long', day);
          dayHeading.appendChild(shortName);
          dayHeading.appendChild(longName);
          dayHeading.setAttribute('aria-label', day + (today === day ? ', aujourd’hui' : ''));
          row.appendChild(dayHeading);
        }

        var items = Object.create(null);
        lane.items.forEach(function (item) { items[item.start] = item; });
        var slotIndex = 0;
        while (slotIndex < slots.length) {
          var item = items[slotIndex];
          var isCurrent = today === day && activeSlot === slotIndex;
          if (item) {
            var span = item.end - item.start;
              var overlapsCurrent = today === day && activeSlot >= item.start && activeSlot < item.end;
              row.appendChild(makeSessionCell(item.session, span, conflicts.ids, overlapsCurrent));
            slotIndex += span;
          } else {
            row.appendChild(makeEmptyCell(day, slotIndex, isCurrent));
            slotIndex += 1;
          }
        }
        tbody.appendChild(row);
      });
    });
    table.appendChild(tbody);
    gridEl.appendChild(table);
    renderWarnings(conflicts);

    if (today) {
      var openingSlot = activeSlot;
      if (openingSlot < 0) openingSlot = new Date().getHours() * 60 < minutes(slots[0].start) ? 0 : slots.length - 1;
      var activeHeading = table.querySelector('thead tr').children[openingSlot + 1];
      if (activeHeading && gridWrap.clientWidth < table.scrollWidth) gridWrap.scrollLeft = Math.max(0, activeHeading.offsetLeft - 56);
    }
    Object.keys(pendingPulseIds).forEach(function (id) {
      window.setTimeout(function () {
        delete pendingPulseIds[id];
        var item = gridEl.querySelector('[data-session-id="' + CSS.escape(id) + '"]');
        if (item) item.classList.remove('is-saved');
      }, 700);
    });
  }

  function renderMeta() {
    titleEl.textContent = schedule.className || 'Mon emploi du temps';
    var groups = schedule.groups.filter(Boolean);
    metaEl.textContent = groups.length ? groups.join(' · ') : 'Classe et groupes facultatifs';
    var fields = metaForm.elements;
    fields.className.value = schedule.className || '';
    fields.groups.value = groups.join(', ');
  }

  function render() {
    if (!schedule) {
      emptyEl.hidden = false;
      editorEl.hidden = true;
      renderSubjects();
      return;
    }
    schedule = cleanSchedule(schedule);
    emptyEl.hidden = true;
    editorEl.hidden = false;
    renderMeta();
    renderSubjects();
    renderGrid();
    var dismissed = false;
    try { dismissed = window.localStorage.getItem(tipKey) === '1'; } catch (error) {}
    tip.hidden = dismissed;
  }

  function endpoint() {
    return new URL('dashboard.php?panel=emploi', document.baseURI).toString();
  }

  async function post(action, values) {
    var body = new URLSearchParams();
    body.set('action', action);
    body.set('csrf_token', root.getAttribute('data-csrf') || '');
    Object.keys(values || {}).forEach(function (key) { body.set(key, values[key]); });
    var response = await fetch(endpoint(), {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
      body: body.toString()
    });
    var result;
    try {
      result = await response.json();
    } catch (error) {
      throw new Error(response.status === 419 ? 'Votre session a expiré. Actualisez la page puis réessayez.' : 'La réponse du serveur est illisible.');
    }
    if (!response.ok || !result || result.ok !== true) {
      throw new Error(result && result.error ? result.error : 'La demande n’a pas abouti. Réessayez.');
    }
    return result;
  }

  function markDirty() {
    if (!schedule) return;
    saveRevision += 1;
    setSaveState('Enregistrement…', false);
    window.clearTimeout(saveTimer);
    saveTimer = window.setTimeout(saveNow, 500);
  }

  async function saveNow() {
    window.clearTimeout(saveTimer);
    if (!schedule || resetting) return;
    if (saving) {
      saveAgain = true;
      return;
    }
    saving = true;
    saveAgain = false;
    var revision = saveRevision;
    var snapshot = copy(schedule);
    try {
      var result = await post('student_timetable_save', { schedule: JSON.stringify(snapshot) });
      if (revision === saveRevision) {
        schedule = cleanSchedule(result.schedule);
        setSaveState('Enregistré automatiquement', false);
        deleteRollback = [];
        Object.keys(pulseAfterSave).forEach(function (id) { pendingPulseIds[id] = true; });
        pulseAfterSave = Object.create(null);
        render();
      } else {
        saveAgain = true;
      }
    } catch (error) {
      setSaveState(error.message || 'Impossible d’enregistrer. Vos changements restent affichés.', true);
      if (deleteRollback.length) {
        deleteRollback.slice().reverse().forEach(function (rollback) {
          if (schedule.sessions.some(function (session) { return session.id === rollback.session.id; })) return;
          schedule.sessions.splice(Math.min(rollback.index, schedule.sessions.length), 0, rollback.session);
          if (rollback.session.externalId) {
            schedule.ignoredImports = schedule.ignoredImports.filter(function (id) { return id !== rollback.session.externalId; });
          }
        });
        if (deleteRollback.length) {
          deleteRollback = [];
          pendingDelete = null;
          window.clearTimeout(pendingDeleteTimer);
          render();
          setStatus('La suppression n’a pas été enregistrée. La séance a été restaurée.', true);
          markDirty();
        }
      }
    } finally {
      saving = false;
      if (saveAgain && !resetting) {
        saveAgain = false;
        window.setTimeout(saveNow, 0);
      }
    }
  }

  function setButtonBusy(button, busy) {
    if (!button) return;
    button.disabled = busy;
    button.setAttribute('aria-busy', busy ? 'true' : 'false');
  }

  function importFailure(error, retry) {
    var message = 'Impossible de récupérer vos données. Réessayez ou créez votre emploi du temps manuellement.';
    var actions = [
      { label: 'Réessayer', onClick: retry },
      { label: 'Créer manuellement', onClick: startManual }
    ];
    setStatus(message + (error && error.message ? ' ' + error.message : ''), true, actions);
  }

  async function fetchSource(action) {
    setStatus('Récupération de vos séances…', false);
    root.setAttribute('aria-busy', 'true');
    try {
      var response = await post(action, {});
      setStatus('', false);
      return response.source;
    } catch (error) {
      importFailure(error, function () { fetchSource(action).then(function (source) {
        if (source) openImportPreview(source, action === 'student_timetable_refresh' ? 'refresh' : 'initial');
      }); });
      return null;
    } finally {
      root.removeAttribute('aria-busy');
    }
  }

  function startManual() {
    schedule = emptySchedule();
    render();
    setStatus('', false);
    markDirty();
    var firstButton = $('[data-session-add]');
    if (firstButton) firstButton.focus({ preventScroll: true });
  }

  function countSelectedImports() {
    return importList.querySelectorAll('[data-import-index]:checked').length;
  }

  function updateImportCount() {
    var selected = countSelectedImports();
    var importable = 0;
    importList.querySelectorAll('[data-import-index]:checked').forEach(function (checkbox) {
      var index = Number(checkbox.getAttribute('data-import-index'));
      if (importSource.items[index] && importSource.items[index].session) importable += 1;
    });
    importConfirm.textContent = 'Importer ' + importable + (importable > 1 ? ' séances' : ' séance');
    var canImportDefaults = importSource && importSource.items.length === 0
      && (importSource.className || importSource.groups.length || importSource.subjects.length);
    importConfirm.disabled = selected === 0 && !canImportDefaults;
  }

  function openImportPreview(source, mode) {
    if (!schedule) schedule = emptySchedule();
    render();
    importSource = source;
    importMode = mode;
    importList.replaceChildren();
    importOptions.hidden = mode === 'initial'
      && !loadedSavedSchedule
      && schedule.sessions.length === 0
      && !schedule.className
      && schedule.groups.length === 0
      && schedule.subjects.length === 0;
    importCaption.textContent = source.items.length
      ? source.items.length + ' séance(s) ou matière(s) trouvée(s) dans les données de vos groupes.'
      : 'Aucune séance institutionnelle n’est liée à vos groupes.';
    var sorted = source.items.map(function (item, index) { return { item: item, index: index }; });
    var sections = Object.create(null);
    sorted.forEach(function (entry) {
      var item = entry.item;
      var group = item.day && days.indexOf(item.day) >= 0 ? item.day : 'Matières à placer';
      if (!sections[group]) {
        sections[group] = node('section', 'student-timetable-import-day');
        sections[group].appendChild(node('h4', '', group));
        importList.appendChild(sections[group]);
      }
      var label = node('label', 'student-timetable-import-row');
      var checkbox = node('input');
      checkbox.type = 'checkbox';
      checkbox.checked = true;
      checkbox.setAttribute('data-import-index', String(entry.index));
      checkbox.addEventListener('change', updateImportCount);
      var copyEl = node('span');
      copyEl.appendChild(node('strong', '', item.subject + (item.code ? ' · ' + item.code : '')));
      copyEl.appendChild(node('small', '', [item.time, item.type, item.group].filter(Boolean).join(' · ') || 'Matière prête à placer'));
      label.appendChild(checkbox);
      label.appendChild(copyEl);
      if (item.needsPlacement) label.appendChild(node('span', 'student-timetable-import-flag', 'À compléter'));
      sections[group].appendChild(label);
    });
    if (!source.items.length) {
      importList.appendChild(node('p', 'student-space-lead', 'Votre compte ne contient pas encore d’horaires. Vous pouvez créer votre emploi du temps manuellement.'));
    }
    importPanel.hidden = false;
    updateImportCount();
    importPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  function mergeSubjects(target, incoming) {
    var map = Object.create(null);
    target.forEach(function (item) {
      var key = String(item.id || item.name || '').toLocaleLowerCase();
      if (key) map[key] = item;
    });
    incoming.forEach(function (item) {
      if (!item || !item.name) return;
      var key = String(item.id || item.name).toLocaleLowerCase();
      map[key] = { id: String(item.id || ''), name: String(item.name), code: String(item.code || '') };
    });
    return Object.keys(map).map(function (key) { return map[key]; });
  }

  function selectedImportRows() {
    var result = [];
    importList.querySelectorAll('[data-import-index]:checked').forEach(function (checkbox) {
      var index = Number(checkbox.getAttribute('data-import-index'));
      if (importSource.items[index]) result.push(importSource.items[index]);
    });
    return result;
  }

  function applySelectedImports() {
    if (!importSource) return;
    var selected = selectedImportRows();
    var modeRadio = importOptions.querySelector('input[name="timetable-import-mode"]:checked');
    var mode = modeRadio ? modeRadio.value : 'merge';
    if (mode === 'replace' && !window.confirm('Remplacer toutes les séances enregistrées par les séances sélectionnées ?')) return;
    var next = copy(schedule || emptySchedule());
    if (mode === 'replace') {
      next.sessions = [];
      next.ignoredImports = [];
    }
    var added = 0;
    var updated = 0;
    var incomingSubjects = [];
    selected.forEach(function (item) {
      var catalog = importSource.subjects.find(function (entry) { return entry.code === item.code && entry.name === item.subject; });
      if (catalog) incomingSubjects.push(catalog);
      if (!item.session) return;
      var incoming = cleanSession(item.session);
      if (!incoming) return;
      next.ignoredImports = next.ignoredImports.filter(function (id) { return id !== incoming.externalId; });
      var existingIndex = next.sessions.findIndex(function (session) { return session.externalId === incoming.externalId; });
      if (existingIndex >= 0) {
        var existing = next.sessions[existingIndex];
        if (existing.source === 'import' && !existing.editedByStudent) {
          incoming.id = existing.id;
          next.sessions[existingIndex] = incoming;
          updated += 1;
        }
      } else {
        next.sessions.push(incoming);
        added += 1;
      }
    });
    next.subjects = mergeSubjects(next.subjects, incomingSubjects);
    if (mode === 'replace' || !next.className) next.className = importSource.className || next.className;
    if (mode === 'replace' || !next.groups.length) next.groups = importSource.groups.slice();
    schedule = next;
    importPanel.hidden = true;
    importSource = null;
    render();
    markDirty();
    if (!selected.some(function (item) { return item.session; })) {
      setStatus('Votre compte ne contient pas encore les horaires. Vos matières sont prêtes : placez-les sur la grille.', false);
    } else {
      setStatus('Import terminé : ' + added + ' séance(s) ajoutée(s), ' + updated + ' mise(s) à jour.', false);
    }
  }

  function refreshImported(source) {
    if (!schedule) schedule = emptySchedule();
    var next = copy(schedule);
    var incomingItems = source.items.filter(function (item) { return item.session; });
    var incomingById = Object.create(null);
    incomingItems.forEach(function (item) { incomingById[item.session.externalId] = item.session; });
    var added = 0;
    var updated = 0;
    next.sessions = next.sessions.map(function (existing) {
      var incoming = incomingById[existing.externalId];
      if (!incoming || existing.source !== 'import' || existing.editedByStudent) return existing;
      var replacement = cleanSession(incoming);
      replacement.id = existing.id;
      if (JSON.stringify(replacement) !== JSON.stringify(existing)) updated += 1;
      return replacement;
    });
    var knownIds = Object.create(null);
    next.sessions.forEach(function (session) {
      if (session.externalId) knownIds[session.externalId] = true;
    });
    incomingItems.forEach(function (item) {
      var incoming = cleanSession(item.session);
      if (knownIds[incoming.externalId] || next.ignoredImports.indexOf(incoming.externalId) >= 0) return;
      next.sessions.push(incoming);
      knownIds[incoming.externalId] = true;
      added += 1;
    });
    next.subjects = mergeSubjects(next.subjects, source.subjects);
    if (!next.className) next.className = source.className;
    if (!next.groups.length) next.groups = source.groups.slice();
    schedule = next;
    render();
    markDirty();
    setStatus('Import actualisé : ' + added + ' séance(s) ajoutée(s), ' + updated + ' mise(s) à jour. Les séances modifiées ou créées par vous ont été conservées.', false);
    if (!source.hasTimedSessions) {
      setStatus('Votre compte ne contient pas encore les horaires. Vos matières sont prêtes : placez-les sur la grille.', false);
    }
  }

  function idForSession() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') return window.crypto.randomUUID();
    return 'session-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10);
  }

  function setSelectedRadio(formElement, name, value) {
    var option = formElement.querySelector('input[name="' + name + '"][value="' + CSS.escape(value || '') + '"]');
    if (option) option.checked = true;
  }

  function refreshEndSlotOptions(selectedValue) {
    var startValue = Number(form.elements.startSlot.value || 0);
    var end = form.elements.endSlot;
    end.replaceChildren();
    for (var index = startValue + 1; index <= slots.length; index += 1) {
      var option = document.createElement('option');
      option.value = String(index);
      option.textContent = slots[index - 1].end;
      end.appendChild(option);
    }
    var selected = Number(selectedValue);
    end.value = String(selected > startValue ? selected : Math.min(slots.length, startValue + 1));
  }

  function fillSlots() {
    var daySelect = form.elements.day;
    daySelect.replaceChildren();
    days.forEach(function (day) {
      var option = document.createElement('option');
      option.value = day;
      option.textContent = day;
      daySelect.appendChild(option);
    });
    var start = form.elements.startSlot;
    start.replaceChildren();
    slots.forEach(function (slot, index) {
      var option = document.createElement('option');
      option.value = String(index);
      option.textContent = slot.start;
      start.appendChild(option);
    });
    start.addEventListener('change', function () { refreshEndSlotOptions(Number(form.elements.endSlot.value)); });
    var colorSelect = form.elements.color;
    colorSelect.replaceChildren();
    colors.forEach(function (color, index) {
      var option = document.createElement('option');
      option.value = String(index);
      option.textContent = color.name;
      colorSelect.appendChild(option);
    });
  }

  function toggleCustomTimes() {
    var enabled = form.elements.customTimes.checked;
    var fields = $('[data-custom-time-fields]');
    fields.hidden = !enabled;
    form.elements.customStartTime.required = enabled;
    form.elements.customEndTime.required = enabled;
    if (enabled && !form.elements.customStartTime.value) {
      var startSlot = Number(form.elements.startSlot.value || 0);
      var endSlot = Number(form.elements.endSlot.value || startSlot + 1);
      form.elements.customStartTime.value = slots[startSlot].start;
      form.elements.customEndTime.value = slots[endSlot - 1].end;
    }
  }

  function openEditor(session, initialCell) {
    form.reset();
    $('[data-form-error]').hidden = true;
    form.dataset.editingId = session ? session.id : '';
    var base = session || {};
    form.elements.subject.value = base.subject || '';
    form.elements.day.value = base.day || (initialCell && initialCell.day) || 'Lundi';
    var startSlot = Number(base.startSlot != null ? base.startSlot : (initialCell ? initialCell.slot : 0));
    var endSlot = Number(base.endSlot != null ? base.endSlot : Math.min(slots.length, startSlot + 1));
    form.elements.startSlot.value = String(startSlot);
    refreshEndSlotOptions(endSlot);
    setSelectedRadio(form, 'type', base.type || 'Cours');
    setSelectedRadio(form, 'placeType', base.placeType || 'Salle');
    form.elements.placeName.value = base.placeName || '';
    form.elements.teacher.value = base.teacher || '';
    form.elements.group.value = base.group || (schedule.groups[0] || '');
    form.elements.color.value = String(Number.isInteger(base.color) ? base.color : 0);
    form.elements.customTimes.checked = Boolean(base.customStartTime || base.customEndTime);
    form.elements.customStartTime.value = base.customStartTime || '';
    form.elements.customEndTime.value = base.customEndTime || '';
    toggleCustomTimes();
    $('[data-editor-title]').textContent = session ? 'Modifier la séance' : 'Ajouter une séance';
    if (session && session.source === 'import') $('[data-editor-title]').textContent = 'Modifier la séance importée';
    if (detailsDialog.open) detailsDialog.close();
    showDialog(editorDialog);
    window.setTimeout(function () { form.elements.subject.focus(); }, 0);
  }

  function showDialog(dialog) {
    if (typeof dialog.showModal === 'function') dialog.showModal();
    else dialog.setAttribute('open', '');
  }

  function closeDialog(dialog) {
    if (typeof dialog.close === 'function') dialog.close();
    else dialog.removeAttribute('open');
  }

  function openSessionDetails(session) {
    currentSessionId = session.id;
    $('[data-details-title]').textContent = session.subject;
    $('[data-details-meta]').textContent = [session.type, session.day, timeText(session), session.group].filter(Boolean).join(' · ');
    $('[data-details-place]').textContent = session.placeName ? session.placeType + ' · ' + session.placeName : 'Lieu non renseigné';
    $('[data-details-teacher]').textContent = session.teacher ? 'Enseignant · ' + session.teacher : '';
    showDialog(detailsDialog);
  }

  function submitSession(event) {
    event.preventDefault();
    var subject = form.elements.subject.value.trim();
    var typeInput = form.querySelector('input[name="type"]:checked');
    var placeInput = form.querySelector('input[name="placeType"]:checked');
    var day = form.elements.day.value;
    var startSlot = Number(form.elements.startSlot.value);
    var endSlot = Number(form.elements.endSlot.value);
    var customStartTime = form.elements.customTimes.checked ? form.elements.customStartTime.value : '';
    var customEndTime = form.elements.customTimes.checked ? form.elements.customEndTime.value : '';
    var error = '';
    if (!subject) error = 'Saisissez le nom de la matière.';
    else if (!typeInput) error = 'Choisissez un type de séance.';
    else if (!days.includes(day)) error = 'Choisissez un jour valide.';
    else if (!Number.isInteger(startSlot) || !Number.isInteger(endSlot) || endSlot <= startSlot) error = 'L’heure de fin doit être après l’heure de début.';
    else if (form.elements.customTimes.checked
      && (!/^\d{2}:\d{2}$/.test(customStartTime) || !/^\d{2}:\d{2}$/.test(customEndTime)
        || minutes(customEndTime) <= minutes(customStartTime))) error = 'Vérifiez les horaires personnalisés.';
    if (error) {
      $('[data-form-error]').textContent = error;
      $('[data-form-error]').hidden = false;
      return;
    }
    var catalogItem = subjectCatalog().find(function (item) {
      return item.name.toLocaleLowerCase() === subject.toLocaleLowerCase()
        || (item.code && item.code.toLocaleLowerCase() === subject.toLocaleLowerCase());
    });
    if (catalogItem) subject = catalogItem.name;
    var oldId = form.dataset.editingId || '';
    var existing = schedule.sessions.find(function (item) { return item.id === oldId; });
    var newSession = {
      id: oldId || idForSession(),
      subject: subject,
      code: catalogItem ? catalogItem.code : (existing ? existing.code : ''),
      type: typeInput.value,
      day: day,
      startSlot: startSlot,
      endSlot: endSlot,
      customStartTime: customStartTime,
      customEndTime: customEndTime,
      placeType: placeInput ? placeInput.value : 'Autre',
      placeName: form.elements.placeName.value.trim(),
      teacher: form.elements.teacher.value.trim(),
      group: form.elements.group.value.trim(),
      weeks: 'ALL',
      color: Number(form.elements.color.value) || 0,
      source: existing && existing.source === 'import' ? 'import' : 'manual',
      externalId: existing ? existing.externalId : '',
      editedByStudent: existing && existing.source === 'import' ? true : false
    };
    if (existing) {
      var existingIndex = schedule.sessions.findIndex(function (item) { return item.id === oldId; });
      schedule.sessions[existingIndex] = newSession;
    } else {
      schedule.sessions.push(newSession);
    }
    if (catalogItem && !schedule.subjects.some(function (item) { return item.id === catalogItem.id; })) {
      schedule.subjects.push(catalogItem);
    } else if (!catalogItem && !schedule.subjects.some(function (item) { return item.name.toLocaleLowerCase() === subject.toLocaleLowerCase(); })) {
      schedule.subjects.push({ id: '', name: subject, code: '' });
    }
    pulseAfterSave[newSession.id] = true;
    closeDialog(editorDialog);
    render();
    markDirty();
    setStatus('Séance enregistrée.', false);
  }

  function duplicateSession(session) {
    var duplicated = copy(session);
    duplicated.id = idForSession();
    duplicated.source = 'manual';
    duplicated.externalId = '';
    duplicated.editedByStudent = false;
    openEditor(duplicated, null);
    form.dataset.editingId = '';
    $('[data-editor-title]').textContent = 'Dupliquer la séance';
  }

  function showUndo(session, index) {
    if (pendingDelete) {
      pendingDelete = null;
      window.clearTimeout(pendingDeleteTimer);
      snackbar.hidden = true;
    }
    pendingDelete = { session: copy(session), index: index };
    deleteRollback.push({ session: copy(session), index: index });
    snackMessage.textContent = 'Séance effacée';
    snackbar.hidden = false;
    window.clearTimeout(pendingDeleteTimer);
    pendingDeleteTimer = window.setTimeout(function () {
      pendingDelete = null;
      snackbar.hidden = true;
    }, 7000);
  }

  function deleteSession(session) {
    var index = schedule.sessions.findIndex(function (item) { return item.id === session.id; });
    if (index < 0) return;
    closeDialog(detailsDialog);
    showUndo(session, index);
    schedule.sessions.splice(index, 1);
    if (session.source === 'import' && session.externalId && !schedule.ignoredImports.includes(session.externalId)) {
      schedule.ignoredImports.push(session.externalId);
    }
    render();
    markDirty();
  }

  function undoDelete() {
    if (!pendingDelete || !schedule) return;
    var record = pendingDelete;
    pendingDelete = null;
    deleteRollback = deleteRollback.filter(function (item) { return item.session.id !== record.session.id; });
    window.clearTimeout(pendingDeleteTimer);
    snackbar.hidden = true;
    if (record.session.externalId) {
      schedule.ignoredImports = schedule.ignoredImports.filter(function (id) { return id !== record.session.externalId; });
    }
    if (!schedule.sessions.some(function (item) { return item.id === record.session.id; })) {
      schedule.sessions.splice(Math.min(record.index, schedule.sessions.length), 0, record.session);
    }
    render();
    markDirty();
    setStatus('Séance restaurée.', false);
  }

  function openMetaEditor() {
    renderMeta();
    showDialog(metaDialog);
    window.setTimeout(function () { metaForm.elements.className.focus(); }, 0);
  }

  function saveMeta(event) {
    event.preventDefault();
    schedule.className = metaForm.elements.className.value.trim();
    schedule.groups = metaForm.elements.groups.value.split(',').map(function (value) { return value.trim(); }).filter(Boolean).slice(0, 8);
    closeDialog(metaDialog);
    render();
    markDirty();
    setStatus('Classe et groupes enregistrés.', false);
  }

  function updateCustomTimes() {
    var checkbox = form.elements.customTimes;
    checkbox.addEventListener('change', toggleCustomTimes);
  }

  function importFromAccount() {
    var button = $('[data-empty-import]');
    setButtonBusy(button, true, 'Importer depuis mon compte');
    fetchSource('student_timetable_import').then(function (source) {
      setButtonBusy(button, false);
      if (source) openImportPreview(source, 'initial');
    }).catch(function () { setButtonBusy(button, false); });
  }

  function refreshFromAccount() {
    var menu = $('.student-timetable-menu');
    if (menu) menu.open = false;
    fetchSource('student_timetable_refresh').then(function (source) {
      if (source) refreshImported(source);
    });
  }

  function prepareMenuActions() {
    $('[data-schedule-edit-meta]').addEventListener('click', function () {
      $('.student-timetable-menu').open = false;
      openMetaEditor();
    });
    $('[data-schedule-refresh]').addEventListener('click', refreshFromAccount);
    $('[data-schedule-export]').addEventListener('click', function () {
      $('.student-timetable-menu').open = false;
      exportPng();
    });
    $('[data-schedule-print]').addEventListener('click', function () {
      $('.student-timetable-menu').open = false;
      document.body.classList.add('student-timetable-print');
      window.print();
    });
    $('[data-schedule-reset]').addEventListener('click', async function () {
      $('.student-timetable-menu').open = false;
      if (!window.confirm('Réinitialiser votre emploi du temps personnel ? Cette action ne modifiera pas les horaires de l’établissement.')) return;
      resetting = true;
      window.clearTimeout(saveTimer);
      root.setAttribute('aria-busy', 'true');
      try {
        while (saving) await new Promise(function (resolve) { window.setTimeout(resolve, 25); });
        saveAgain = false;
        await post('student_timetable_reset', {});
        schedule = null;
        importPanel.hidden = true;
        render();
        setStatus('Votre emploi du temps personnel a été réinitialisé.', false);
      } catch (error) {
        setStatus(error.message || 'Impossible de réinitialiser votre emploi du temps.', true);
        if (schedule) markDirty();
      } finally {
        resetting = false;
        root.removeAttribute('aria-busy');
      }
    });
  }

  function sessionLanesForDay(daySessions) {
    return buildLanes(daySessions).map(function (lane) { return lane.items; });
  }

  function drawWrappedText(context, text, x, y, maxWidth, lineHeight, maxLines) {
    var words = String(text || '').split(/\s+/);
    var line = '';
    var lines = [];
    words.forEach(function (word) {
      var next = line ? line + ' ' + word : word;
      if (context.measureText(next).width > maxWidth && line) {
        lines.push(line);
        line = word;
      } else line = next;
    });
    if (line) lines.push(line);
    lines.slice(0, maxLines).forEach(function (value, index) {
      context.fillText(value, x, y + index * lineHeight);
    });
  }

  function exportPng() {
    if (!schedule) return;
    var dayWidth = 118;
    var slotWidth = 180;
    var headerHeight = 78;
    var rowHeight = 104;
    var width = dayWidth + slotWidth * slots.length;
    var visibleDays = days.slice();
    var dayRows = visibleDays.map(function (day) {
      var daySessions = schedule.sessions.filter(function (item) { return item.day === day; });
      var lanes = sessionLanesForDay(daySessions);
      return { day: day, lanes: lanes, height: Math.max(1, lanes.length) * rowHeight };
    });
    var height = headerHeight + dayRows.reduce(function (sum, row) { return sum + row.height; }, 0);
    var canvas = document.createElement('canvas');
    canvas.width = width * 2;
    canvas.height = height * 2;
    var context = canvas.getContext('2d');
    if (!context) {
      setStatus('Impossible de préparer l’image sur cet appareil.', true);
      return;
    }
    context.scale(2, 2);
    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, width, height);
    context.fillStyle = '#14221d';
    context.font = '600 23px Outfit, sans-serif';
    context.fillText(schedule.className || 'Emploi du temps', 18, 30);
    context.fillStyle = '#53645b';
    context.font = '13px Outfit, sans-serif';
    context.fillText(schedule.groups.join(' · '), 18, 52);
    context.fillStyle = '#f1f5f2';
    context.fillRect(0, headerHeight - 24, width, 38);
    context.strokeStyle = '#c9d4ce';
    context.lineWidth = 1;
    context.font = '600 12px Outfit, sans-serif';
    context.fillStyle = '#34423a';
    context.fillText('Jour', 18, headerHeight);
    slots.forEach(function (slot, index) {
      var x = dayWidth + index * slotWidth;
      context.fillText(slot.start + ' – ' + slot.end, x + 8, headerHeight);
    });
    var y = headerHeight + 14;
    dayRows.forEach(function (row) {
      context.fillStyle = '#25352d';
      context.font = '600 14px Outfit, sans-serif';
      context.fillText(row.day, 18, y + 28);
      context.strokeStyle = '#d6ded9';
      context.beginPath();
      context.moveTo(0, y - 12);
      context.lineTo(width, y - 12);
      context.stroke();
      row.lanes.forEach(function (lane, laneIndex) {
        lane.forEach(function (item) {
          var session = item.session;
          var color = colors[session.color] || colors[0];
          var x = dayWidth + item.start * slotWidth + 4;
          var boxY = y + laneIndex * rowHeight + 4;
          var boxWidth = Math.max(50, (item.end - item.start) * slotWidth - 8);
          context.fillStyle = color.value + '33';
          context.fillRect(x, boxY, boxWidth, rowHeight - 8);
          context.strokeStyle = color.value;
          context.strokeRect(x, boxY, boxWidth, rowHeight - 8);
          context.fillStyle = '#24372d';
          context.font = '600 13px Outfit, sans-serif';
          drawWrappedText(context, session.subject, x + 8, boxY + 19, boxWidth - 16, 16, 2);
          context.fillStyle = '#4c5d53';
          context.font = '11px Outfit, sans-serif';
          context.fillText(session.type + ' · ' + timeText(session), x + 8, boxY + 57);
          var location = [session.placeType, session.placeName].filter(Boolean).join(' ');
          if (location) context.fillText(location.slice(0, 35), x + 8, boxY + 74);
        });
      });
      y += row.height;
    });
    function download(blob) {
      if (!blob) {
        setStatus('Impossible de créer l’image.', true);
        return;
      }
      var url = URL.createObjectURL(blob);
      var link = document.createElement('a');
      link.href = url;
      link.download = 'emploi-du-temps.png';
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
      setStatus('Image de la semaine téléchargée.', false);
    }
    if (typeof canvas.toBlob === 'function') canvas.toBlob(download, 'image/png');
    else {
      var data = canvas.toDataURL('image/png');
      var binary = atob(data.split(',')[1]);
      var bytes = new Uint8Array(binary.length);
      for (var i = 0; i < binary.length; i += 1) bytes[i] = binary.charCodeAt(i);
      download(new Blob([bytes], { type: 'image/png' }));
    }
  }

  function installEvents() {
    $('[data-empty-import]').addEventListener('click', importFromAccount);
    $('[data-empty-manual]').addEventListener('click', startManual);
    $('[data-session-add]').addEventListener('click', function () { openEditor(null, null); });
    $('[data-dismiss-tip]').addEventListener('click', function () {
      tip.hidden = true;
      try { window.localStorage.setItem(tipKey, '1'); } catch (error) {}
    });
    $('[data-import-close]').addEventListener('click', function () { importPanel.hidden = true; });
    $('[data-import-cancel]').addEventListener('click', function () { importPanel.hidden = true; });
    $('[data-import-confirm]').addEventListener('click', applySelectedImports);
    $('[data-editor-close]').addEventListener('click', function () { closeDialog(editorDialog); });
    $('[data-editor-cancel]').addEventListener('click', function () { closeDialog(editorDialog); });
    $('[data-details-close]').addEventListener('click', function () { closeDialog(detailsDialog); });
    $('[data-meta-close]').addEventListener('click', function () { closeDialog(metaDialog); });
    $('[data-meta-cancel]').addEventListener('click', function () { closeDialog(metaDialog); });
    $('[data-details-edit]').addEventListener('click', function () {
      var session = schedule.sessions.find(function (item) { return item.id === currentSessionId; });
      if (session) openEditor(session, null);
    });
    $('[data-details-duplicate]').addEventListener('click', function () {
      var session = schedule.sessions.find(function (item) { return item.id === currentSessionId; });
      if (session) duplicateSession(session);
    });
    $('[data-details-delete]').addEventListener('click', function () {
      var session = schedule.sessions.find(function (item) { return item.id === currentSessionId; });
      if (session) deleteSession(session);
    });
    undoButton.addEventListener('click', undoDelete);
    form.addEventListener('submit', submitSession);
    form.elements.customTimes.addEventListener('change', toggleCustomTimes);
    metaForm.addEventListener('submit', saveMeta);
    gridEl.addEventListener('click', function (event) {
      var sessionButton = event.target.closest('[data-session-id]');
      if (sessionButton) {
        var session = schedule.sessions.find(function (item) { return item.id === sessionButton.getAttribute('data-session-id'); });
        if (session) openSessionDetails(session);
        return;
      }

      function watchPanelVisibility() {
        var panel = root.closest('[data-sheet="emploi"]');
        if (!panel || !panel.hidden || typeof MutationObserver !== 'function') return;
        var observer = new MutationObserver(function () {
          if (!panel.hidden && schedule) renderGrid();
        });
        observer.observe(panel, { attributes: true, attributeFilter: ['hidden'] });
      }
      var emptyButton = event.target.closest('[data-add-day]');
      if (emptyButton) {
        openEditor(null, {
          day: emptyButton.getAttribute('data-add-day'),
          slot: Number(emptyButton.getAttribute('data-add-slot'))
        });
      }
    });
    prepareMenuActions();
    window.addEventListener('afterprint', function () { document.body.classList.remove('student-timetable-print'); });
    [detailsDialog, editorDialog, metaDialog].forEach(function (dialog) {
      dialog.addEventListener('click', function (event) {
        if (event.target === dialog) closeDialog(dialog);
      });
    });
  }

  fillSlots();
  updateCustomTimes();
  installEvents();
  render();
  watchPanelVisibility();
})();
