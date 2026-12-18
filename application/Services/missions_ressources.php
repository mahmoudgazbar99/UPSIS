<?php
declare(strict_types=1);

require_once app_path('layout.php');
require_once app_path('support/service_accounts.php');
require_once app_path('support/cdc_store.php');
require_once app_path('support/mission_ressources.php');

require_login();
[$slug, $userId] = mission_operator([MR_READER, MR_LIBRARY, MR_SUPPORT]);
if (!mr_access($slug, $userId)) {
    http_response_code(403);
    exit('Accès réservé aux profils habilités.');
}
$reader = $slug === MR_READER;
$title = (string) (service_account_catalog()[$slug]['title'] ?? 'Personnel administratif et technique');
$tabs = $reader ? ['catalogue' => 'Catalogue', 'aide' => 'Assistance informatique', 'suivi' => 'Mes demandes'] : ['suivi' => 'Demandes reçues'];
if ($slug === MR_LIBRARY) {
    $tabs['catalogue'] = 'Catalogue';
}
$view = is_string($_GET['vue'] ?? null) && isset($tabs[$_GET['vue']]) ? $_GET['vue'] : array_key_first($tabs);
$page = max(1, min(100000, (int) ($_GET['page'] ?? 1)));
$q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 180) : '';
$type = in_array($_GET['type'] ?? '', MR_TYPES, true) ? $_GET['type'] : '';
$available = ($_GET['disponible'] ?? '') === '1';
$url = 'missions_ressources.php?embed=1' . (is_admin() ? '&service=' . rawurlencode($slug) : '');
$GLOBALS['mr_url'] = $url;
$GLOBALS['mr_slug'] = $slug;
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($post) {
    verify_csrf();
}
$error = null;
$ready = false;
try {
    $pdo = db();
    cdc_store_ensure();
    mr_schema($pdo);
    if ($post) {
        try {
            if (is_admin() && $reader) {
                throw new DomainException('L’administrateur consulte les demandes. Le personnel utilise son compte.');
            }
            mr_handle($pdo, $slug, $userId, $_POST);
            header('Location: ' . $url . '&vue=suivi', true, 303);
            exit;
        } catch (DomainException $exception) {
            $error = $exception->getMessage();
        }
    }
    $offset = ($page - 1) * 20;
    $rows = match ($view) {
        'catalogue' => mr_catalogue($pdo, $q, $type, $available, $offset),
        'suivi' => mr_requests($pdo, $slug, $userId, $offset),
        default => [],
    };
    $history = $view === 'suivi'
        ? mr_history($pdo, $slug, $userId, array_column(array_slice($rows, 0, 20), 'id_demande'))
        : [];
    $ready = true;
} catch (Throwable $exception) {
    $error = 'Le service est momentanément indisponible. Vérifiez le suivi avant de réessayer.';
}

function mr_form(array $categories, ?int $document = null): void
{
    ?>
    <form method="post" action="<?= e($GLOBALS['mr_url'] ?? '') ?>" class="service-desk-form">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="create">
      <?php if (function_exists('is_admin') && is_admin()): ?><input type="hidden" name="service" value="<?= e((string) ($GLOBALS['mr_slug'] ?? '')) ?>"><?php endif; ?>
      <?php if ($document !== null): ?>
        <input type="hidden" name="document" value="<?= $document ?>">
      <?php else: ?>
        <label>Objet <input class="form-control" name="sujet" required minlength="2" maxlength="180"></label>
      <?php endif; ?>
      <label>Catégorie
        <select class="form-select" name="categorie">
          <?php foreach ($categories as $category): ?><option><?= e($category) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label>Priorité proposée
        <select class="form-select" name="priorite">
          <?php foreach (MR_PRIORITY as $priority): ?><option><?= e($priority) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label>Description du besoin et impact
        <textarea class="form-control" name="description" required minlength="3" maxlength="2000" rows="3"></textarea>
      </label>
      <small>Ne communiquez aucun mot de passe, code d’accès ou renseignement confidentiel.</small>
      <button class="btn btn-primary">Envoyer la demande</button>
    </form>
    <?php
}

page_head($title, 'home', 'assets/institutional-services.css?v=2');
?>
<div class="service-desk">
  <h1 class="h3"><?= e($title) ?></h1>
  <nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Rubriques">
    <?php foreach ($tabs as $key => $label): ?>
      <a href="<?= e($url . '&vue=' . $key) ?>" class="btn <?= $key === $view ? 'btn-primary' : 'btn-outline-primary' ?>"
         <?= $key === $view ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
    <?php if (!$reader): ?>
      <a class="btn btn-outline-primary" href="operations_metier.php?embed=1&amp;service=<?= e($slug) ?>">Registre du service</a>
    <?php endif; ?>
  </nav>
  <?php if ($error !== null): ?><p class="service-desk-notice" role="alert"><?= e($error) ?></p><?php endif; ?>
  <?php if ($ready): ?>
    <?php if ($view === 'aide'): ?>
      <section class="app-card service-fiche">
        <h2 class="h5">Demander une assistance informatique</h2>
        <p>Précisez le matériel ou l’application concernée. La demande ne modifie pas vos droits d’accès.</p>
        <?php mr_form(MR_CATEGORIES); ?>
      </section>
    <?php elseif ($view === 'catalogue'): ?>
      <form method="get" action="missions_ressources.php" class="app-card service-desk-form mb-3">
        <input type="hidden" name="embed" value="1">
        <input type="hidden" name="vue" value="catalogue">
        <?php if (is_admin()): ?><input type="hidden" name="service" value="<?= e($slug) ?>"><?php endif; ?>
        <label>Titre ou auteur <input class="form-control" type="search" name="q" maxlength="180" value="<?= e($q) ?>"></label>
        <label>Type de document
          <select class="form-select" name="type">
            <option value="">Tous les supports</option>
            <?php foreach (MR_TYPES as $option): ?><option <?= $option === $type ? 'selected' : '' ?>><?= e($option) ?></option><?php endforeach; ?>
          </select>
        </label>
        <label class="d-flex align-items-center"><input type="checkbox" name="disponible" value="1" <?= $available ? 'checked' : '' ?>> Disponibles uniquement</label>
        <button class="btn btn-primary">Rechercher</button>
      </form>
      <?php if ($reader): ?>
        <details class="app-card service-fiche mb-3">
          <summary>Proposer une acquisition ou demander une recherche documentaire</summary>
          <?php mr_form(['Suggestion d’acquisition', 'Recherche documentaire']); ?>
        </details>
      <?php endif; ?>
      <div class="service-desk-list">
        <?php if (!$rows): ?><p>Aucun document ne correspond à ces critères.</p><?php endif; ?>
        <?php foreach (array_slice($rows, 0, 20) as $book): ?>
          <article class="app-card service-fiche text-break">
            <h2 class="h5"><?= e($book['titre']) ?></h2>
            <p><?= e($book['auteur']) ?> · <?= e($book['type_document']) ?> n°<?= (int) $book['id_document'] ?> · <?= e($book['situation']) ?></p>
            <?php if ($reader):
                $choices = ['Accès documentaire'];
                if ($book['type_document'] !== 'Ressource numérique') {
                    array_unshift($choices, 'Réservation');
                    if ($book['situation'] === 'Disponible') {
                        array_unshift($choices, 'Prêt');
                    }
                }
                ?>
              <details><summary>Faire une demande auprès de la bibliothèque</summary>
                <?php mr_form($choices, (int) $book['id_document']); ?>
              </details>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="service-desk-list">
        <?php if (!$rows): ?><p>Aucune demande à afficher.</p><?php endif; ?>
        <?php foreach (array_slice($rows, 0, 20) as $item):
            $number = (int) $item['id_demande'];
            $actions = mr_actions($item, $slug, $userId);
            ?>
          <article class="app-card service-fiche text-break">
            <h2 class="h5">N°<?= $number ?> · <?= e($item['sujet']) ?></h2>
            <p><strong><?= e($item['statut']) ?></strong> · <?= e($item['categorie']) ?> · Priorité : <?= e($item['priorite']) ?> · <?= e($item['creation']) ?></p>
            <?php if (!$reader): ?>
              <p>Personnel n°<?= (int) $item['demandeur'] ?> · <?= e((string) $item['demandeur_nom']) ?>
                <?php if ($item['agent']): ?> · Agent n°<?= (int) $item['agent'] ?><?php endif; ?>
              </p>
            <?php endif; ?>
            <p><?= nl2br(e($item['description'])) ?></p>
            <?php if ($item['id_document']): ?><p>Document n°<?= (int) $item['id_document'] ?></p><?php endif; ?>
            <?php if ($item['date_pret']): ?>
              <p>Prêt du <?= e($item['date_pret']) ?> · Retour prévu le <?= e($item['echeance']) ?>
                <?php if ($item['date_retour']): ?> · Restitué le <?= e($item['date_retour']) ?>
                <?php elseif ($item['echeance'] < date('Y-m-d')): ?><strong class="text-danger">En retard</strong><?php endif; ?>
              </p>
            <?php endif; ?>
            <?php foreach ($history[$number] ?? [] as $event): ?>
              <p class="mb-1"><?= e($event['creation']) ?> · <?= e($event['statut']) ?> <?= nl2br(e($event['message'])) ?></p>
            <?php endforeach; ?>
            <?php if ($actions): ?>
              <form class="service-desk-form" method="post" action="<?= e($url) ?>">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <?php if (is_admin()): ?><input type="hidden" name="service" value="<?= e($slug) ?>"><?php endif; ?>
                <input type="hidden" name="demande" value="<?= $number ?>">
                <input type="hidden" name="revision" value="<?= (int) $item['revision'] ?>">
                <?php if (in_array('lend', $actions, true)): ?>
                  <label>Date de retour prévue (obligatoire pour un prêt)
                    <input class="form-control" type="date" name="echeance" min="<?= date('Y-m-d') ?>">
                  </label>
                <?php endif; ?>
                <label>Message partagé (obligatoire pour une réponse, un refus, une réouverture ou un retour)
                  <textarea class="form-control" name="message" maxlength="1000" rows="2"></textarea>
                </label>
                <div class="d-flex flex-wrap gap-2">
                  <?php foreach ($actions as $action): ?>
                    <button class="btn btn-outline-primary" name="action" value="<?= e($action) ?>"><?= e(MR_ACTIONS[$action]) ?></button>
                  <?php endforeach; ?>
                </div>
              </form>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php if ($page > 1 || count($rows) > 20):
        $base = $url . '&' . http_build_query(['vue' => $view, 'q' => $q, 'type' => $type, 'disponible' => (int) $available]);
        ?>
      <nav class="d-flex gap-3 mt-3" aria-label="Pagination">
        <?php if ($page > 1): ?><a href="<?= e($base . '&page=' . ($page - 1)) ?>">Précédent</a><?php endif; ?>
        <?php if (count($rows) > 20): ?><a href="<?= e($base . '&page=' . ($page + 1)) ?>">Suivant</a><?php endif; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</div>
<?php page_foot(); ?>
