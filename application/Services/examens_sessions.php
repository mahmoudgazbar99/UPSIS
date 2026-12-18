<?php
declare(strict_types=1);

require_once app_path('layout.php');
require_once app_path('support/cdc_store.php');
require_once app_path('support/mission_academique_examens.php');
require_service_desk('examens-et-resultats');

$errors = [];
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($post) {
    verify_csrf();
}
$ready = true;
try {
    cdc_store_ensure();
    mission_exam_schema(db());
} catch (Throwable $exception) {
    $ready = false;
}
if ($ready && $post) {
    try {
        if (($_POST['action'] ?? '') === 'verrouiller') {
            $errors = cdc_store_exam_lock((int) ($_POST['id_session'] ?? 0));
        } else {
            mission_exam_save(db(), $_POST);
        }
    } catch (InvalidArgumentException $exception) {
        $errors = [$exception->getMessage()];
    } catch (Throwable $exception) {
        $errors = ['salle' => 'La session n’a pas pu être enregistrée.'];
    }
    if ($errors === [] && !headers_sent()) {
        flash('success', (string) ($_POST['action'] ?? '') === 'verrouiller' ? 'La session est verrouillée.' : 'La session d’examen est placée.');
        header('Location: examens_sessions.php?embed=1');
        exit;
    }
}

$sessions = [];
try {
    if ($ready) {
        $sessions = db()->query('SELECT s.id_session, s.matiere, s.salle, s.debut, s.fin, s.statut,
            p.formation, p.niveau, p.groupe, p.session_label, p.surveillant, p.capacite, p.convoques
            FROM examen_session s LEFT JOIN examen_planification p ON p.id_session = s.id_session
            ORDER BY s.debut DESC')->fetchAll();
    }
} catch (Throwable $exception) {
    $ready = false;
}

page_head('Sessions d’examen', 'home', 'assets/institutional-services.css?v=2');
?>
<div class="service-desk">
  <p class="eyebrow mb-1">Examens</p>
  <h1 class="h3 mb-2">Sessions d’examen</h1>
  <p class="text-secondary service-desk-lead">Utilisez les mêmes libellés pour chaque salle, groupe et surveillant. Le contrôle des chevauchements repose sur ces libellés et sur les capacités déclarées.</p>
  <?php if ($errors !== []): ?>
    <div class="service-desk-notice" role="alert"><ul class="mb-0"><?php foreach ($errors as $message): ?><li><?= e((string) $message) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>
  <?php if (!$ready): ?>
    <p class="service-desk-notice">Les sessions ne sont pas joignables pour le moment.</p>
  <?php else: ?>
    <form class="app-card service-desk-form" method="post" action="examens_sessions.php?embed=1">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <h2 class="h5">Nouvelle épreuve</h2>
      <label>Matière <input class="form-control" name="matiere" required maxlength="160"></label>
      <?php foreach (['formation' => 'Formation', 'niveau' => 'Niveau', 'groupe' => 'Groupe ou promotion', 'session_label' => 'Session', 'surveillant' => 'Surveillant'] as $key => $label): ?>
        <label><?= e($label) ?><input class="form-control" name="<?= e($key) ?>" required maxlength="100"></label>
      <?php endforeach; ?>
      <label>Salle <input class="form-control" name="salle" required maxlength="80"></label>
      <label>Capacité de la salle<input type="number" class="form-control" name="capacite" required min="1" max="9999"></label>
      <label>Nombre de convoqués<input type="number" class="form-control" name="convoques" required min="1" max="9999"></label>
      <label>Début <input class="form-control" type="datetime-local" name="debut" required></label>
      <label>Fin <input class="form-control" type="datetime-local" name="fin" required></label>
      <button class="btn btn-primary" type="submit">Placer l’épreuve</button>
    </form>
    <section class="service-desk-list" aria-label="Épreuves placées">
      <h2 class="h5">Épreuves placées</h2>
      <?php if ($sessions === []): ?>
        <p class="service-desk-empty">Aucune épreuve pour le moment.</p>
      <?php else: ?>
        <div class="table-responsive app-card"><table class="table mb-0"><tbody>
          <?php foreach ($sessions as $session): ?>
            <tr><td><?= e((string) $session['matiere']) ?> · <?= e((string) $session['salle']) ?> · <?= e((string) $session['debut']) ?> → <?= e((string) $session['fin']) ?> · <?= e((string) ($session['statut'] ?? 'Ouverte')) ?>
              <?php if ($session['formation'] !== null): ?>
                <div><?= e($session['session_label']) ?> · <?= e($session['formation']) ?> · <?= e($session['niveau']) ?> · <?= e($session['groupe']) ?> · Surveillance : <?= e($session['surveillant']) ?> · <?= (int) $session['convoques'] ?>/<?= (int) $session['capacite'] ?> places</div>
              <?php else: ?>
                <div>Ancienne épreuve : seule la salle est contrôlée.</div>
              <?php endif; ?>
              <?php if ((string) ($session['statut'] ?? 'Ouverte') !== 'Verrouillée'): ?>
                <form method="post" action="examens_sessions.php?embed=1" class="d-inline">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="verrouiller">
                  <input type="hidden" name="id_session" value="<?= (int) $session['id_session'] ?>">
                  <button class="btn btn-outline-light btn-sm" type="submit">Verrouiller</button>
                </form>
              <?php endif; ?>
            </td></tr>
          <?php endforeach; ?>
        </tbody></table></div>
      <?php endif; ?>
    </section>
  <?php endif; ?>
</div>
<?php
page_foot();
