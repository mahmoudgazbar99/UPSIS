<?php
declare(strict_types=1);
require_once app_path('layout.php');
require_admin();
ensure_teacher_active(db());

$types = [
    'etudiant' => 'Étudiant',
    'enseignant' => 'Enseignant',
    'finance' => 'Finance',
    'stage' => 'Stage',
    'scolarite' => 'Scolarité',
    'service' => 'Services',
];
$type = (string) ($_GET['type'] ?? $_POST['type'] ?? '');
if (!isset($types[$type])) {
    $type = '';
}
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $type !== '') {
    verify_csrf();
    $accountId = filter_input(INPUT_POST, 'account_id', FILTER_VALIDATE_INT) ?: 0;
    $active = (int) ($_POST['active'] ?? -1);
    if ($accountId < 1 || !in_array($active, [0, 1], true)) {
        $error = 'Compte invalide.';
    } else {
        try {
            if ($type === 'etudiant') {
                ensure_etudiant_compte_table(db());
                db()->prepare('UPDATE etudiant_compte SET active = ?, auth_generation = auth_generation + 1 WHERE id_compte = ?')->execute([$active, $accountId]);
                $label = 'Étudiant #' . $accountId;
            } elseif ($type === 'enseignant') {
                db()->prepare('UPDATE enseignant SET active = ?, auth_generation = auth_generation + 1 WHERE id_enseignant = ?')->execute([$active, $accountId]);
                $label = 'Enseignant #' . $accountId;
            } elseif ($type === 'finance') {
                db()->prepare('UPDATE finance_user SET active = ?, auth_generation = auth_generation + 1 WHERE id_finance = ?')->execute([$active, $accountId]);
                $label = 'Finance #' . $accountId;
            } elseif ($type === 'scolarite') {
                access_ensure();
                db()->prepare('UPDATE scolarite_user SET active = ?, auth_generation = auth_generation + 1 WHERE id_scolarite = ?')->execute([$active, $accountId]);
                $label = 'Scolarité #' . $accountId;
            } elseif ($type === 'service') {
                service_accounts_ensure();
                $update = db()->prepare("UPDATE service_user SET active = ?, auth_generation = auth_generation + 1 WHERE id_service = ? AND password <> '!' AND nom <> ''");
                $update->execute([$active, $accountId]);
                if (!$update->rowCount()) {
                    throw new RuntimeException('Attribuez d’abord le compte dans Modifier les comptes.');
                }
                $label = 'Service #' . $accountId;
            } else {
                access_ensure();
                db()->prepare('UPDATE stage_user SET active = ?, auth_generation = auth_generation + 1 WHERE id_stage = ?')->execute([$active, $accountId]);
                $label = 'Stage #' . $accountId;
            }
            audit_record('compte', $active === 1 ? 'activer' : 'desactiver', $label);
            $message = $active === 1 ? 'Compte activé.' : 'Compte désactivé.';
        } catch (PDOException $exception) {
            $error = 'Impossible de changer l’état du compte.';
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        }
    }
}

$accounts = [];
if ($type === 'etudiant') {
    ensure_etudiant_compte_table(db());
    $accounts = db()->query('SELECT c.id_compte AS id, CONCAT(e.prenom, " ", e.nom) AS label, e.cin_passeport AS login, c.active FROM etudiant_compte c INNER JOIN etudiant e ON e.id_etudiant = c.id_etudiant ORDER BY e.nom, e.prenom')->fetchAll();
} elseif ($type === 'enseignant') {
    $accounts = db()->query('SELECT id_enseignant AS id, CONCAT(prenom, " ", nom) AS label, cin AS login, active FROM enseignant ORDER BY nom, prenom')->fetchAll();
} elseif ($type === 'finance') {
    $accounts = db()->query('SELECT id_finance AS id, username AS label, username AS login, active FROM finance_user ORDER BY username')->fetchAll();
} elseif ($type === 'scolarite') {
    access_ensure();
    $accounts = db()->query('SELECT id_scolarite AS id, nom AS label, username AS login, active FROM scolarite_user ORDER BY username')->fetchAll();
} elseif ($type === 'stage' && stage_accounts_table_exists()) {
    $accounts = db()->query('SELECT id_stage AS id, cin AS label, cin AS login, active FROM stage_user ORDER BY cin')->fetchAll();
} elseif ($type === 'service' || $type === '') {
    service_accounts_ensure();
    $catalog = service_account_catalog();
    $accounts = db()->query('SELECT id_service AS id, nom, username AS login, service_slug, active FROM service_user ORDER BY active, service_slug, username')->fetchAll();
    foreach ($accounts as &$serviceAccount) {
        $serviceAccount['label'] = (string) ($catalog[$serviceAccount['service_slug']]['title'] ?? $serviceAccount['nom']);
    }
    unset($serviceAccount);
}

page_head('Activer ou désactiver', 'accounts');
?>
<div class="mb-4">
  <p class="eyebrow">Gestion des comptes</p>
  <h1 class="display-6 fw-bold mb-1">Activer / désactiver</h1>
  <p class="text-secondary mb-0">Choisissez un type de compte, puis changez son état.</p>
</div>
<?php if ($type === '' || $type === 'service'): ?>
<div class="card app-card mb-4"><div class="card-body p-4 pb-2"><h2 class="h5 mb-1">Comptes des services</h2><p class="text-secondary mb-0">Activez ou désactivez le bureau correspondant.</p></div><div class="table-responsive"><table class="table table-dark align-middle mb-0">
  <thead><tr><th>Service</th><th>Identifiant</th><th>État</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($accounts as $account): ?>
    <tr>
      <td><?= e($account['label']) ?><small class="d-block text-secondary"><?= e($account['nom']) ?></small></td>
      <td class="text-break"><?= e($account['login']) ?></td>
      <td class="<?= account_is_active_value($account['active']) ? 'text-success' : 'text-secondary' ?>"><?= account_is_active_value($account['active']) ? 'Actif' : 'Inactif' ?></td>
      <td>
        <?php if ($account['nom'] === ''): ?>
          <a class="btn btn-sm btn-outline-info" href="<?= e(account_screen_href('modifier_comptes.php', ['type'=>'service', 'edit'=>$account['id']])) ?>">Attribuer</a>
        <?php else: ?>
        <form method="post">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="type" value="service">
          <?php if (($_GET['embed'] ?? '') === '1'): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
          <input type="hidden" name="account_id" value="<?= (int) $account['id'] ?>">
          <input type="hidden" name="active" value="<?= account_is_active_value($account['active']) ? '0' : '1' ?>">
          <button class="btn btn-sm <?= account_is_active_value($account['active']) ? 'btn-outline-warning' : 'btn-outline-success' ?>" type="submit"><?= account_is_active_value($account['active']) ? 'Désactiver' : 'Activer' ?></button>
        </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$accounts): ?><tr><td colspan="4" class="text-center text-secondary py-4">Aucun compte de service.</td></tr><?php endif; ?>
  </tbody>
</table></div></div>
<?php endif; ?>
<div class="account-type-grid mb-4">
  <?php foreach ($types as $key => $label): ?>
    <a class="account-type-card <?= $type === $key ? 'is-selected' : '' ?>" href="<?= e(account_screen_href('activer_comptes.php', ['type' => $key])) ?>">
      <span><?= e($label) ?></span>
      <strong><?= $type === $key ? 'Sélectionné' : 'Ouvrir' ?></strong>
    </a>
  <?php endforeach; ?>
</div>
<?php if ($message): ?><div class="alert alert-success"><?= e($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<?php if ($type !== '' && $type !== 'service'): ?>
<div class="card app-card"><div class="table-responsive"><table class="table table-dark align-middle mb-0">
  <thead><tr><th>Compte</th><th>Identifiant</th><th>État</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($accounts as $account): ?>
    <tr>
      <td><?= e((string) $account['label']) ?></td>
      <td><?= e((string) $account['login']) ?></td>
      <td class="<?= (int) $account['active'] === 1 ? 'text-success' : 'text-secondary' ?>"><?= (int) $account['active'] === 1 ? 'Actif' : 'Inactif' ?></td>
      <td>
        <form method="post">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="type" value="<?= e($type) ?>">
          <input type="hidden" name="account_id" value="<?= (int) $account['id'] ?>">
          <input type="hidden" name="active" value="<?= (int) $account['active'] === 1 ? '0' : '1' ?>">
          <button class="btn btn-sm <?= (int) $account['active'] === 1 ? 'btn-outline-warning' : 'btn-outline-success' ?>" type="submit"><?= (int) $account['active'] === 1 ? 'Désactiver' : 'Activer' ?></button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$accounts): ?><tr><td colspan="4" class="text-center text-secondary py-4">Aucun compte <?= e($types[$type]) ?>.</td></tr><?php endif; ?>
  </tbody>
</table></div></div>
<?php endif; ?>
<?php page_foot();
