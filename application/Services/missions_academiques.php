<?php
declare(strict_types=1);

require_once app_path('layout.php');
require_once app_path('support/mission_academique.php');
require_login();

$mission = mission_service();
if ($mission === '') {
    http_response_code(403);
    exit('Accès réservé au service habilité.');
}
$partner = $mission === 'partenaires-de-stage';
$title = (string) (service_account_catalog()[$mission]['title'] ?? ($partner ? 'Partenaires et établissements de stage' : 'Direction pédagogique'));
$url = 'missions_academiques.php' . (app_is_embedded() ? '?embed=1' : '');
if (is_admin()) {
    $url .= (str_contains($url, '?') ? '&' : '?') . 'service=' . rawurlencode($mission);
}
$error = '';
$rows = $indicators = null;
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($post) {
    verify_csrf();
}
try {
    if ($partner) {
        mission_capacity_schema(db());
    }
    try {
        if ($post) {
            if ($partner) {
                mission_propose(db(), $_POST);
            } else {
                mission_followups(db(), $_POST);
            }
            flash('success', $partner ? 'Proposition transmise au service des stages.' : 'Suivi enregistré.');
            header('Location: ' . $url, true, 303);
            exit;
        }
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    }
    $rows = $partner ? mission_capacities(db()) : mission_followups(db(), null);
    if (!$partner) {
        $indicators = mission_teaching(db());
    }
} catch (Throwable $exception) {
    $error = $rows === null ? 'Le registre est indisponible.' : 'Les indicateurs sont indisponibles.';
}
page_head($title, 'home', 'assets/institutional-services.css?v=2');
?>
<div class="service-desk">
  <h1 class="h3"><?= e($title) ?></h1>
  <?php if ($error !== ''): ?><p role="alert" class="alert alert-warning"><?= e($error) ?></p><?php endif; ?>
  <?php if ($rows !== null && $partner): ?>
    <p class="text-secondary">Les places proposées restent prévisionnelles jusqu’à leur confirmation par le service des stages. Aucune affectation n’est créée.</p>
    <form class="app-card service-desk-form" method="post" action="<?= e($url) ?>">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <?php if (is_admin()): ?><input type="hidden" name="service" value="<?= e($mission) ?>"><?php endif; ?>
      <h2 class="h5">Proposer des places</h2>
      <?php foreach (['unite' => 'Service ou unité', 'specialite' => 'Spécialité', 'niveau' => 'Niveau de formation', 'type_stage' => 'Type de stage'] as $field => $label): ?>
        <label><?= e($label) ?><input class="form-control" name="<?= e($field) ?>" maxlength="100" required></label>
      <?php endforeach; ?>
      <label>Début<input type="date" class="form-control" name="debut" required></label>
      <label>Fin<input type="date" class="form-control" name="fin" required></label>
      <label>Places proposées<input type="number" class="form-control" name="places" min="1" max="9999" required></label>
      <button class="btn btn-primary">Transmettre</button>
    </form>
    <h2 class="h5 mt-4">Mes propositions</h2>
    <?php require app_path('support/mission_academique_capacites.php'); ?>
  <?php elseif ($rows !== null): ?>
    <h2 class="h5 mt-4">Emploi du temps · cycle de référence</h2>
    <p class="text-secondary">Les créneaux programmés ne constituent pas une preuve de réalisation. Les décomptes distincts sont propres à chaque ligne.</p>
    <?php if ($indicators === []): ?><p>Aucun créneau programmé.</p>
    <?php elseif ($indicators !== null): ?>
      <div class="table-responsive app-card"><table class="table mb-0">
        <thead><tr><th>Semestre</th><th>Semaine</th><th>Groupes</th><th>Matières</th><th>Enseignants</th><th>Créneaux</th><th>Sans enseignant</th></tr></thead>
        <tbody><?php foreach ($indicators as $line): ?>
          <tr><th><?= e((string) $line['semestre']) ?></th>
            <?php foreach (['semaine','groupes','matieres','enseignants','seances','sans_enseignant'] as $key): ?>
              <td><?= (int) $line[$key] ?></td>
            <?php endforeach; ?>
          </tr>
        <?php endforeach; ?></tbody>
      </table></div>
    <?php endif; ?>
    <form class="app-card service-desk-form mt-4" method="post" action="<?= e($url) ?>">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <?php if (is_admin()): ?><input type="hidden" name="service" value="<?= e($mission) ?>"><?php endif; ?>
      <h2 class="h5">Planifier une action de soutien</h2>
      <label>Groupe ou promotion (sans nom individuel)<input class="form-control" name="public_cible" maxlength="100" required></label>
      <label>Mesure pédagogique<input class="form-control" name="mesure" maxlength="300" required></label>
      <label>Échéance<input class="form-control" name="echeance" type="date" required></label>
      <button class="btn btn-primary" name="action" value="planifier">Planifier</button>
    </form>
    <h2 class="h5 mt-4">Mes actions de suivi</h2>
    <?php if (!$rows): ?><p>Aucune action enregistrée.</p><?php endif; ?>
    <?php foreach ($rows as $row): ?>
      <article class="app-card p-3 mb-2 text-break">
        <h3 class="h6"><?= e($row['public_cible']) ?> · <?= e($row['echeance']) ?></h3>
        <p><?= e($row['mesure']) ?></p>
        <?php if ($row['cloture'] !== null): ?>
          <p>Clôturée le <?= e($row['cloture']) ?> · <?= e($row['bilan']) ?></p>
        <?php else: ?>
          <form class="d-flex flex-wrap align-items-end gap-2" method="post" action="<?= e($url) ?>">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <?php if (is_admin()): ?><input type="hidden" name="service" value="<?= e($mission) ?>"><?php endif; ?>
            <input type="hidden" name="reference" value="<?= e($row['reference']) ?>">
            <label class="flex-grow-1"><?= $row['echeance'] < date('Y-m-d') ? 'Échéance dépassée · ' : '' ?>Bilan<input class="form-control" name="bilan" maxlength="300" required></label>
            <button class="btn btn-secondary" name="action" value="clore">Clôturer</button>
          </form>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
<?php page_foot(); ?>
