<?php
declare(strict_types=1);

require_once app_path('layout.php');
require_once app_path('support/institutional_services.php');
require_once app_path('support/cdc_store.php');
require_once app_path('support/mission_logistique.php');

require_login();
try {
    $scope = ml_scope();
} catch (DomainException $error) {
    http_response_code(403);
    exit($error->getMessage());
}

$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($post) {
    verify_csrf();
}
$message = '';
$data = null;
try {
    cdc_store_ensure();
    ml_ensure(db());
    if ($post) {
        try {
            ml_handle(db(), $_POST);
            flash('success', 'Opération enregistrée.');
            header('Location: ' . ml_page_url(), true, 303);
            exit;
        } catch (DomainException $error) {
            $message = $error->getMessage();
        } catch (Throwable $error) {
            $message = 'Enregistrement impossible. Vérifiez les références et actualisez le dossier.';
        }
    }
    $data = ml_rows(db());
} catch (Throwable $error) {
    $message = 'Le suivi logistique est momentanément indisponible.';
}

function ml_form(string $action, int $id = 0): void
{
    echo '<form method="post" action="' . e(ml_page_url()) . '" class="service-desk-form mb-3">';
    echo '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
    echo '<input type="hidden" name="action" value="' . e($action) . '">';
    if (is_admin()) {
        echo '<input type="hidden" name="service" value="' . e(ml_scope()) . '">';
    }
    if ($id) {
        $field = in_array($action, ML_ACTIONS[ML_STORE], true) ? 'id_piece' : 'id_intervention';
        echo '<input type="hidden" name="' . $field . '" value="' . $id . '">';
    }
}

$title = institutional_service($scope)['title'];
page_head($title, 'home', 'assets/institutional-services.css?v=2');
?>
<div class="service-desk">
  <a class="service-desk-back" href="operations_metier.php?embed=1&amp;service=<?= e($scope) ?>"><?= e($title) ?></a>
  <h1 class="h3 mt-3"><?= $scope === ML_STORE ? 'Demandes de pièces' : 'Maintenance des équipements de laboratoire' ?></h1>
  <?php if ($message !== ''): ?><p class="service-desk-notice" role="alert"><?= e($message) ?></p><?php endif; ?>
  <?php if ($data !== null): ?>
    <?php if ($scope === ML_LAB): ?>
      <section class="app-card p-3 mb-3">
        <h2 class="h5">Signaler une panne</h2>
        <p>Le signalement place l’équipement en maintenance jusqu’au contrôle du laboratoire. Vérifiez les réservations existantes.</p>
        <?php if (!$data['equipment']): ?>
          <p>Aucun équipement disponible. Consultez le registre du laboratoire.</p>
        <?php else: ?>
          <?php ml_form('signaler'); ?>
            <label>Équipement<select class="form-select" name="id_equipement" required>
              <option value="">Choisir un équipement</option>
              <?php foreach ($data['equipment'] as $item): ?>
                <option value="<?= (int) $item['id_equipement'] ?>">N°<?= (int) $item['id_equipement'] ?> · <?= e($item['nom'] . ' · ' . $item['lieu']) ?></option>
              <?php endforeach; ?>
            </select></label>
            <label>Priorité proposée<select class="form-select" name="priorite">
              <?php foreach (ML_PRIORITIES as $priority): ?><option><?= e($priority) ?></option><?php endforeach; ?>
            </select></label>
            <label>Anomalie, risques et mesures prises<textarea class="form-control" name="demande" required minlength="8" maxlength="500"></textarea></label>
            <button class="btn btn-primary">Transmettre au service technique</button>
          </form>
        <?php endif; ?>
      </section>
    <?php endif; ?>
    <?php if (!$data['jobs'] && !$data['parts']): ?><p class="service-desk-empty">Aucun dossier à afficher.</p><?php endif; ?>
    <?php foreach ($data['jobs'] as $job): $id = (int) $job['id_intervention']; ?>
      <article class="app-card p-3 mb-3">
        <h2 class="h5">Intervention n°<?= $id ?> · <?= e($job['nom']) ?> (n°<?= (int) $job['id_equipement'] ?>) · <?= e($job['lieu']) ?></h2>
        <p><strong><?= $job['remise'] ? 'Remis en service' : e($job['situation']) ?></strong> · Priorité proposée : <?= e($job['priorite']) ?> · <?= e($job['created_at']) ?></p>
        <p><?= e($job['demande']) ?></p>
        <?php if ($job['planifiee']): ?><p>Prévue le <?= e($job['planifiee']) ?> · <?= e($job['intervenant']) ?></p><?php endif; ?>
        <?php if ($job['cloturee']): ?><p>Rapport du <?= e($job['cloturee']) ?> : <?= e($job['rapport']) ?></p><?php endif; ?>
        <?php if ($job['remise']): ?><p>Contrôle du <?= e($job['remise']) ?> : <?= e($job['controle']) ?></p><?php endif; ?>
        <?php if ($scope === ML_TECH): ?>
          <?php foreach ($data['parts'][$id] ?? [] as $part): ?>
            <p>Pièce n°<?= (int) $part['id_piece'] ?> · <?= e($part['code'] . ' · ' . $part['nom'] . ' × ' . $part['quantite'] . ' · ' . $part['statut']) ?>
            <?= $part['id_mouvement'] ? ' · Sortie n°' . (int) $part['id_mouvement'] : e(' ' . ($part['decision'] ?? '')) ?></p>
          <?php endforeach; ?>
          <?php if ($job['situation'] === 'Signalée'): ?>
            <?php ml_form('planifier', $id); ?>
              <label>Autorisation du Secrétariat général (référence)<input class="form-control" name="autorisation" required maxlength="100"></label>
              <label>Date prévue<input class="form-control" type="date" min="<?= date('Y-m-d') ?>" name="date" required></label>
              <label>Intervenant désigné<input class="form-control" name="intervenant" required maxlength="120"></label>
              <button class="btn btn-primary">Planifier</button>
            </form>
          <?php elseif ($job['situation'] === 'Planifiée'): ?>
            <?php if ($data['articles']): ?>
              <details class="mb-3"><summary>Demander une pièce au magasin</summary>
                <?php ml_form('demander', $id); ?>
                  <label>Article<select class="form-select" name="id_article" required>
                    <option value="">Choisir un article</option>
                    <?php foreach ($data['articles'] as $item): ?>
                      <option value="<?= (int) $item['id_article'] ?>"><?= e($item['code'] . ' · ' . $item['nom'] . ' (' . $item['unite'] . ')') ?></option>
                    <?php endforeach; ?>
                  </select></label>
                  <label>Quantité<input class="form-control" type="number" min="1" name="quantite" required></label>
                  <label>Justification<input class="form-control" name="motif" required maxlength="300"></label>
                  <button class="btn btn-primary">Transmettre au magasin</button>
                </form>
              </details>
            <?php else: ?><p>Aucun article référencé au magasin.</p><?php endif; ?>
            <?php ml_form('clore', $id); ?>
              <label>Diagnostic, travaux, pièces utilisées et résultat<textarea class="form-control" name="rapport" required minlength="8" maxlength="1000"></textarea></label>
              <button class="btn btn-primary">Clôturer les travaux et demander le contrôle</button>
            </form>
          <?php endif; ?>
        <?php elseif ($job['cloturee'] && !$job['remise']): ?>
          <?php ml_form('remettre', $id); ?>
            <label>Vérifications effectuées et résultat conforme<textarea class="form-control" name="controle" required minlength="8" maxlength="500"></textarea></label>
            <button class="btn btn-primary">Confirmer la remise en service</button>
          </form>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
    <?php if ($scope === ML_STORE): ?>
      <p>Service technique et maintenance · Enregistrez la sortie uniquement après autorisation et remise signée.</p>
      <?php foreach ($data['parts'] as $group): foreach ($group as $part): $id = (int) $part['id_piece']; ?>
        <article class="app-card p-3 mb-3">
          <h2 class="h5">Demande n°<?= $id ?> · <?= e($part['code'] . ' · ' . $part['nom']) ?></h2>
          <p>Intervention n°<?= (int) $part['id_intervention'] ?> · <?= e($part['creation'] . ' · ' . $part['statut']) ?></p>
          <p><?= e($part['motif']) ?> · Demande : <?= e($part['quantite'] . ' ' . $part['unite']) ?> · Stock : <?= (int) $part['stock'] ?></p>
          <?php if ($part['statut'] === 'Transmise'): ?>
            <?php if ($part['stock'] >= $part['quantite']): ?>
              <?php ml_form('servir', $id); ?>
                <label>Autorisation du Secrétariat général (référence)<input class="form-control" name="decision" required maxlength="200"></label>
                <label>Réceptionnaire<input class="form-control" name="receptionnaire" required maxlength="100"></label>
                <label>Référence unique du bon de remise signé<input class="form-control" name="bon_signe" required maxlength="100"></label>
                <button class="btn btn-primary">Enregistrer la sortie</button>
              </form>
            <?php endif; ?>
            <?php ml_form('indisponible', $id); ?>
              <label>Motif d’indisponibilité<input class="form-control" name="decision" required maxlength="200"></label>
              <button class="btn btn-outline-secondary">Signaler l’indisponibilité</button>
            </form>
          <?php else: ?>
            <p><?= e($part['decision']) ?><?= $part['id_mouvement'] ? e(' · Sortie n°' . $part['id_mouvement'] . ' · Bon ' . $part['bon_signe'] . ' · ' . $part['receptionnaire']) : '' ?></p>
          <?php endif; ?>
        </article>
      <?php endforeach; endforeach; ?>
    <?php endif; ?>
  <?php endif; ?>
</div>
<?php page_foot(); ?>
