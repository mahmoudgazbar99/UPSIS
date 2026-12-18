<?php
declare(strict_types=1);

$review = mission_reviewer();
if (!$rows): ?>
  <p>Aucune proposition enregistrée.</p>
<?php endif; ?>
<?php foreach ($rows as $row): ?>
  <article class="app-card p-3 mb-3 text-break">
    <h3 class="h6">
      <?php if ($review): ?>Partenaire n°<?= (int) $row['partenaire'] ?> · <?= e((string) $row['nom']) ?> — <?php endif; ?>
      <?= e($row['unite']) ?> · <?= e($row['specialite']) ?>
    </h3>
    <p class="mb-1"><?= e($row['type_stage']) ?> · <?= e($row['niveau']) ?> · Du <?= e($row['debut']) ?> au <?= e($row['fin']) ?></p>
    <p class="mb-1"><strong><?= e($row['statut']) ?></strong> · Places proposées : <?= (int) $row['places'] ?> · Transmise le <?= e($row['creation']) ?></p>
    <?php if ($row['decision'] !== null): ?>
      <p class="mb-0">Places confirmées : <?= (int) $row['confirmees'] ?> · Décision du <?= e($row['decision']) ?> : <?= e($row['reponse']) ?></p>
    <?php elseif ($review): ?>
      <form method="post" action="stage_bureau.php?section=capacites<?= e(app_is_embedded() ? '&embed=1' : '') ?>" class="d-flex flex-wrap align-items-end gap-2 mt-3">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="capacite">
        <input type="hidden" name="reference" value="<?= e($row['reference']) ?>">
        <label>Places à confirmer<input class="form-control" type="number" name="confirmees" min="1" max="<?= (int) $row['places'] ?>" value="<?= (int) $row['places'] ?>"></label>
        <label class="flex-grow-1">Réponse au partenaire<input class="form-control" name="reponse" maxlength="300" required></label>
        <button class="btn btn-primary" name="decision" value="confirmer">Confirmer</button>
        <button class="btn btn-outline-danger" name="decision" value="refuser">Refuser</button>
      </form>
    <?php endif; ?>
  </article>
<?php endforeach; ?>
