<?php
declare(strict_types=1);

require_once app_path('layout.php');
require_once app_path('support/institutional_services.php');
$slug = (string) ($_GET['service'] ?? $_POST['service'] ?? '');
require_service_desk($slug);

$service = institutional_service($slug);
if ($service === null) {
    http_response_code(404);
    page_head('Service introuvable', 'home', 'assets/institutional-services.css?v=2');
    echo '<div class="service-desk"><h1 class="h3">Ce bureau n’existe pas.</h1><p><a href="services_institutionnels.php?embed=1">Retour aux services</a></p></div>';
    page_foot();
    exit;
}

$requestedPage = max(1, (int) ($_GET['page'] ?? $_POST['page'] ?? 1));
$errors = [];
$draft = [
    'titre' => '',
    'detail' => '',
    'complement' => '',
    'nature' => $service['natures'][0],
    'statut' => $service['situations'][0],
];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'creer');
    if ($action === 'situation') {
        $updated = false;
        try {
            $updated = institutional_service_update_situation(
                (int) ($_POST['id_fiche'] ?? 0),
                $slug,
                trim((string) ($_POST['statut'] ?? ''))
            );
        } catch (Throwable $exception) {
            $updated = false;
        }
        flash($updated ? 'success' : 'danger', $updated ? 'La situation a été mise à jour.' : 'La situation n’a pas pu être modifiée.');
    } else {
        $draft = [
            'titre' => trim((string) ($_POST['titre'] ?? '')),
            'detail' => trim((string) ($_POST['detail'] ?? '')),
            'complement' => trim((string) ($_POST['complement'] ?? '')),
            'nature' => trim((string) ($_POST['nature'] ?? '')),
            'statut' => trim((string) ($_POST['statut'] ?? '')),
        ];
        $errors = institutional_service_validate($slug, $draft);
        if ($errors === []) {
            try {
                $identity = app_user_identity();
                institutional_service_save($slug, $draft, trim($identity['name'] . ' · ' . $identity['role']));
                flash('success', 'La fiche a été enregistrée.');
                $draft = [
                    'titre' => '',
                    'detail' => '',
                    'complement' => '',
                    'nature' => $service['natures'][0],
                    'statut' => $service['situations'][0],
                ];
            } catch (Throwable $exception) {
                flash('danger', 'La fiche n’a pas pu être enregistrée.');
            }
        }
    }
    if ($errors === [] && !headers_sent()) {
        $stayPage = $action === 'situation' ? max(1, (int) ($_POST['page'] ?? 1)) : 1;
        $location = 'service_institutionnel.php?embed=1&service=' . rawurlencode($slug);
        if ($stayPage > 1) {
            $location .= '&page=' . $stayPage;
        }
        header('Location: ' . $location);
        exit;
    }
}

$fiches = [];
$ficheWindow = institutional_service_page_window(0, 1, 20);
$storageReady = true;
try {
    $ficheWindow = institutional_service_page_window(institutional_service_fiche_count($slug), $requestedPage, 20);
    $fiches = institutional_service_fiches($slug, $ficheWindow['offset'], $ficheWindow['per_page']);
} catch (Throwable $exception) {
    $storageReady = false;
}

page_head($service['title'], 'home', 'assets/institutional-services.css?v=2');
?>
<div class="service-desk">
  <p class="mb-2"><a class="service-desk-back" href="services_institutionnels.php?embed=1">Tous les services</a></p>
  <p class="eyebrow mb-1">Bureau</p>
  <h1 class="h3 mb-2"><?= e($service['title']) ?></h1>
  <p class="text-secondary service-desk-lead"><?= e($service['welcome']) ?></p>

  <?php if ($errors !== []): ?>
    <div class="service-desk-notice" role="alert">
      <strong>La fiche n’est pas encore enregistrée.</strong>
      <ul class="mb-0"><?php foreach ($errors as $message): ?><li><?= e($message) ?></li><?php endforeach; ?></ul>
    </div>
  <?php endif; ?>

  <div class="service-desk-layout">
    <form class="app-card service-desk-form" method="post" action="service_institutionnel.php?embed=1&amp;service=<?= e(rawurlencode($slug)) ?>">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="service" value="<?= e($slug) ?>">
      <input type="hidden" name="action" value="creer">
      <input type="hidden" name="page" value="<?= (int) $ficheWindow['page'] ?>">
      <h2 class="h5">Nouvelle fiche</h2>
      <label><?= e($service['primary_label']) ?>
        <input class="form-control" name="titre" maxlength="180" required value="<?= e($draft['titre']) ?>" autocomplete="off">
      </label>
      <label><?= e($service['detail_label']) ?>
        <input class="form-control" name="detail" maxlength="180" value="<?= e($draft['detail']) ?>" autocomplete="off">
      </label>
      <label><?= e($service['nature_label']) ?>
        <select class="form-select" name="nature">
          <?php foreach ($service['natures'] as $nature): ?>
            <option value="<?= e($nature) ?>"<?= $draft['nature'] === $nature ? ' selected' : '' ?>><?= e($nature) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><?= e($service['situation_label']) ?>
        <select class="form-select" name="statut">
          <?php foreach ($service['situations'] as $situation): ?>
            <option value="<?= e($situation) ?>"<?= $draft['statut'] === $situation ? ' selected' : '' ?>><?= e($situation) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><?= e($service['note_label']) ?>
        <textarea class="form-control" name="complement" maxlength="500" rows="3"><?= e($draft['complement']) ?></textarea>
      </label>
      <button class="btn btn-primary" type="submit">Enregistrer la fiche</button>
    </form>

    <section class="service-desk-list" aria-label="Fiches enregistrées">
      <h2 class="h5">Fiches</h2>
      <?php if (!$storageReady): ?>
        <p class="service-desk-notice" role="status">Les fiches ne peuvent pas être lues pour le moment.</p>
      <?php elseif ($fiches === []): ?>
        <p class="service-desk-empty">Aucune fiche pour le moment. La première peut rester très simple.</p>
      <?php else: ?>
        <?= institutional_service_pager_html($slug, $ficheWindow) ?>
        <?php foreach ($fiches as $fiche): ?>
          <article class="app-card service-fiche">
            <header>
              <h3><?= e((string) $fiche['titre']) ?></h3>
              <span class="service-situation"><?= e((string) $fiche['statut']) ?></span>
            </header>
            <?php if (trim((string) $fiche['detail']) !== ''): ?><p><?= e((string) $fiche['detail']) ?></p><?php endif; ?>
            <p class="service-fiche-meta"><?= e((string) $fiche['nature']) ?><?php if (trim((string) $fiche['created_by']) !== ''): ?> · <?= e((string) $fiche['created_by']) ?><?php endif; ?></p>
            <?php if (trim((string) $fiche['complement']) !== ''): ?><p class="text-secondary mb-2"><?= e((string) $fiche['complement']) ?></p><?php endif; ?>
            <form method="post" action="service_institutionnel.php?embed=1&amp;service=<?= e(rawurlencode($slug)) ?>" class="service-situation-form">
              <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
              <input type="hidden" name="service" value="<?= e($slug) ?>">
              <input type="hidden" name="action" value="situation">
              <input type="hidden" name="page" value="<?= (int) $ficheWindow['page'] ?>">
              <input type="hidden" name="id_fiche" value="<?= (int) $fiche['id_fiche'] ?>">
              <label class="visually-hidden" for="situation-<?= (int) $fiche['id_fiche'] ?>">Nouvelle situation</label>
              <select class="form-select" id="situation-<?= (int) $fiche['id_fiche'] ?>" name="statut">
                <?php foreach ($service['situations'] as $situation): ?>
                  <option value="<?= e($situation) ?>"<?= (string) $fiche['statut'] === $situation ? ' selected' : '' ?>><?= e($situation) ?></option>
                <?php endforeach; ?>
              </select>
              <button class="btn btn-outline-light btn-sm" type="submit">Mettre à jour</button>
            </form>
          </article>
        <?php endforeach; ?>
        <?= institutional_service_pager_html($slug, $ficheWindow) ?>
      <?php endif; ?>
    </section>
  </div>
</div>
<?php
page_foot();
