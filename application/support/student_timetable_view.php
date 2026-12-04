<?php
declare(strict_types=1);
?>
<?php if ($studentScheduleError !== ''): ?>
  <p class="student-space-lead student-timetable-error"><?= e($studentScheduleError) ?></p>
<?php endif; ?>
<div class="student-timetable" data-student-timetable data-student-id="<?= (int) $studentId ?>" data-csrf="<?= e(csrf_token()) ?>" data-slots="<?= e(json_encode(student_timetable_slots(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
  <script type="application/json" data-schedule-initial><?= json_encode($studentSchedule, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
  <p class="student-timetable-status" data-schedule-status role="status" aria-live="polite" aria-atomic="true"></p>
  <section class="student-timetable-empty" data-schedule-empty hidden aria-labelledby="studentTimetableEmptyTitle">
    <div class="student-timetable-empty-mark" aria-hidden="true"><i class="bi bi-calendar-week"></i></div>
    <div>
      <h2 id="studentTimetableEmptyTitle">Votre semaine, à votre façon</h2>
      <p>Choisissez une base importée ou placez vos séances une à une.</p>
    </div>
    <div class="student-timetable-start-actions">
      <button type="button" class="student-timetable-primary" data-empty-import>
        <i class="bi bi-arrow-down-circle" aria-hidden="true"></i>
        <span><strong>Importer depuis mon compte</strong><small>Récupérez automatiquement vos matières, votre classe et vos groupes.</small></span>
      </button>
      <button type="button" class="student-timetable-secondary" data-empty-manual>
        <i class="bi bi-pencil-square" aria-hidden="true"></i>
        <span><strong>Créer manuellement</strong><small>Ajoutez vos cours, TD et TP un par un.</small></span>
      </button>
    </div>
  </section>

  <div class="student-timetable-editor" data-schedule-editor hidden>
    <header class="student-timetable-heading">
      <div>
        <p class="student-timetable-eyebrow">Semaine type</p>
        <h2 data-schedule-title>Mon emploi du temps</h2>
        <p class="student-timetable-meta" data-schedule-meta></p>
      </div>
      <div class="student-timetable-actions">
        <button type="button" class="student-timetable-primary student-timetable-add" data-session-add>
          <i class="bi bi-plus-lg" aria-hidden="true"></i> Ajouter une séance
        </button>
        <details class="student-timetable-menu">
          <summary aria-label="Autres actions" title="Autres actions"><i class="bi bi-three-dots" aria-hidden="true"></i></summary>
          <div class="student-timetable-menu-popover">
            <button type="button" data-schedule-refresh><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Actualiser les imports</button>
            <button type="button" data-schedule-edit-meta><i class="bi bi-people" aria-hidden="true"></i> Modifier classe et groupes</button>
            <button type="button" data-schedule-export><i class="bi bi-download" aria-hidden="true"></i> Exporter en image</button>
            <button type="button" data-schedule-print><i class="bi bi-printer" aria-hidden="true"></i> Imprimer / PDF</button>
            <button type="button" class="is-danger" data-schedule-reset><i class="bi bi-trash3" aria-hidden="true"></i> Réinitialiser</button>
          </div>
        </details>
      </div>
    </header>
    <aside class="student-timetable-tip" data-schedule-tip hidden>
      <i class="bi bi-hand-index-thumb" aria-hidden="true"></i>
      <span>Touchez une case vide pour ajouter une séance.</span>
      <button type="button" data-dismiss-tip aria-label="Masquer ce conseil"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
    </aside>
    <p class="student-timetable-save-state" data-save-state role="status">Enregistré automatiquement</p>
    <div class="student-timetable-warning" data-overlap-warning role="status" hidden></div>
    <div class="student-timetable-import" data-import-panel hidden>
      <div class="student-timetable-import-heading">
        <div><h3>Importer vos séances</h3><p data-import-caption></p></div>
        <button type="button" class="student-timetable-icon-button" data-import-close aria-label="Fermer l’aperçu"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
      </div>
      <div class="student-timetable-import-options" data-import-options hidden>
        <label><input type="radio" name="timetable-import-mode" value="merge" checked> Fusionner avec mon emploi</label>
        <label><input type="radio" name="timetable-import-mode" value="replace"> Remplacer mon emploi</label>
      </div>
      <div class="student-timetable-import-list" data-import-list></div>
      <div class="student-timetable-import-footer">
        <button type="button" class="student-timetable-secondary" data-import-cancel>Annuler</button>
        <button type="button" class="student-timetable-primary" data-import-confirm disabled>Importer 0 séance</button>
      </div>
    </div>
    <div class="student-timetable-grid-wrap" data-grid-wrap tabindex="0" aria-label="Grille hebdomadaire. Faites défiler horizontalement pour voir les horaires.">
      <div data-schedule-grid></div>
    </div>
    <p class="student-timetable-key" aria-hidden="true"><span></span> Aujourd’hui</p>
    <datalist id="student-timetable-subjects" data-subject-options></datalist>
  </div>

  <dialog class="student-timetable-dialog" data-session-details aria-labelledby="studentSessionDetailsTitle">
    <div class="student-timetable-dialog-head">
      <div><p class="student-timetable-eyebrow">Détail de la séance</p><h2 id="studentSessionDetailsTitle" data-details-title></h2></div>
      <button type="button" class="student-timetable-icon-button" data-details-close aria-label="Fermer"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
    </div>
    <p class="student-timetable-detail-meta" data-details-meta></p>
    <p class="student-timetable-detail-place" data-details-place></p>
    <p class="student-timetable-detail-teacher" data-details-teacher></p>
    <div class="student-timetable-dialog-actions">
      <button type="button" class="student-timetable-primary" data-details-edit>Modifier</button>
      <button type="button" class="student-timetable-secondary" data-details-duplicate>Dupliquer</button>
      <button type="button" class="student-timetable-danger" data-details-delete>Effacer</button>
    </div>
  </dialog>

  <dialog class="student-timetable-dialog" data-session-editor aria-labelledby="studentSessionEditorTitle">
    <form data-session-form novalidate>
      <div class="student-timetable-dialog-head">
        <div><p class="student-timetable-eyebrow">Votre séance</p><h2 id="studentSessionEditorTitle" data-editor-title>Ajouter une séance</h2></div>
        <button type="button" class="student-timetable-icon-button" data-editor-close aria-label="Fermer"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
      </div>
      <p class="student-timetable-form-error" data-form-error role="alert" hidden></p>
      <label class="student-timetable-field">Matière
        <input name="subject" type="text" list="student-timetable-subjects" maxlength="120" autocomplete="off" required placeholder="Ex. Anatomie fonctionnelle" data-subject-input>
      </label>
      <fieldset class="student-timetable-choice">
        <legend>Type</legend>
        <label><input type="radio" name="type" value="Cours" checked><span>Cours</span></label>
        <label><input type="radio" name="type" value="TD"><span>TD</span></label>
        <label><input type="radio" name="type" value="TP"><span>TP</span></label>
      </fieldset>
      <div class="student-timetable-field-row">
        <label class="student-timetable-field">Jour<select name="day" required data-session-day></select></label>
        <label class="student-timetable-field">Début<select name="startSlot" required data-start-slot></select></label>
        <label class="student-timetable-field">Fin<select name="endSlot" required data-end-slot></select></label>
      </div>
      <label class="student-timetable-check"><input type="checkbox" name="customTimes" data-custom-times> Horaires personnalisés</label>
      <div class="student-timetable-field-row" data-custom-time-fields hidden>
        <label class="student-timetable-field">Heure de début<input name="customStartTime" type="time" inputmode="numeric"></label>
        <label class="student-timetable-field">Heure de fin<input name="customEndTime" type="time" inputmode="numeric"></label>
      </div>
      <fieldset class="student-timetable-choice">
        <legend>Lieu</legend>
        <label><input type="radio" name="placeType" value="Amphi"><span>Amphi</span></label>
        <label><input type="radio" name="placeType" value="Salle" checked><span>Salle</span></label>
        <label><input type="radio" name="placeType" value="Labo"><span>Labo</span></label>
        <label><input type="radio" name="placeType" value="Autre"><span>Autre</span></label>
      </fieldset>
      <label class="student-timetable-field">Nom du lieu<input name="placeName" maxlength="80" autocomplete="off" placeholder="Bâtiment, salle…"></label>
      <details class="student-timetable-advanced">
        <summary>Enseignant, groupe et couleur</summary>
        <div class="student-timetable-field-row">
          <label class="student-timetable-field">Enseignant<input name="teacher" maxlength="100" autocomplete="name"></label>
          <label class="student-timetable-field">Groupe<input name="group" maxlength="80"></label>
        </div>
        <label class="student-timetable-field">Couleur<select name="color" data-color-select></select></label>
      </details>
      <div class="student-timetable-dialog-actions">
        <button type="button" class="student-timetable-secondary" data-editor-cancel>Annuler</button>
        <button type="submit" class="student-timetable-primary">Enregistrer</button>
      </div>
    </form>
  </dialog>

  <dialog class="student-timetable-dialog" data-schedule-meta-dialog aria-labelledby="studentTimetableMetaTitle">
    <form data-schedule-meta-form>
      <div class="student-timetable-dialog-head">
        <div><p class="student-timetable-eyebrow">Repères personnels</p><h2 id="studentTimetableMetaTitle">Classe et groupes</h2></div>
        <button type="button" class="student-timetable-icon-button" data-meta-close aria-label="Fermer"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
      </div>
      <label class="student-timetable-field">Classe<input name="className" maxlength="100" placeholder="Ex. 2e année · Informatique"></label>
      <label class="student-timetable-field">Groupes<input name="groups" maxlength="500" placeholder="Séparez les groupes par une virgule"></label>
      <p class="student-timetable-field-hint">Ces repères sont personnels et peuvent être laissés vides.</p>
      <div class="student-timetable-dialog-actions">
        <button type="button" class="student-timetable-secondary" data-meta-cancel>Annuler</button>
        <button type="submit" class="student-timetable-primary">Enregistrer</button>
      </div>
    </form>
  </dialog>

  <div class="student-timetable-snackbar" data-schedule-snackbar role="status" aria-live="polite" hidden>
    <span data-snackbar-message></span>
    <button type="button" data-undo-delete>Annuler</button>
  </div>
</div>
