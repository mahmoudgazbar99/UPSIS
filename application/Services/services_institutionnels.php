<?php
declare(strict_types=1);

require_once app_path('layout.php');
require_once app_path('support/institutional_services.php');
require_once app_path('support/cdc_store.php');
require_once app_path('support/mission_access.php');
require_service_hub();

$counts = [];
$deskReady = true;
try {
    $counts = institutional_services_counts();
    foreach (cdc_store_operation_counts() as $slug => $total) {
        $counts[$slug] = (int) ($counts[$slug] ?? 0) + (int) $total;
    }
} catch (Throwable $exception) {
    $deskReady = false;
}

page_head('Services de l’établissement', 'home', 'assets/institutional-services.css?v=2');
?>
<div class="service-desk">
  <p class="eyebrow mb-1">Nouveaux bureaux</p>
  <h1 class="h3 mb-2">Services de l’établissement</h1>
  <p class="text-secondary service-desk-lead">Ces services n’avaient pas encore leur place dans le portail. Chacun a maintenant un bureau simple : une fiche, une nature, une situation. On pourra l’enrichir ensuite, sans rien casser de ce qui existe déjà.</p>
  <?php if (!$deskReady): ?>
    <p class="service-desk-notice" role="status">Les fiches ne sont pas encore joignables. Les bureaux restent visibles, et le compteur reviendra dès que la base répond.</p>
  <?php endif; ?>
  <div class="service-desk-grid">
    <?= institutional_services_cards_html($counts) ?>
  </div>
  <h2 class="h5 mt-4 mb-2">Missions CDC à compte personnel</h2>
  <p class="text-secondary service-desk-lead">Profils séparés du CDC. L’administrateur peut ouvrir le bureau ; l’usage courant reste le compte attribué à la personne concernée.</p>
  <div class="service-desk-grid">
    <?php foreach (mission_profiles() as $slug => [$title, $welcome, $page]): ?>
      <a class="service-desk-card" href="<?= e($page) ?>.php?embed=1&amp;service=<?= e(rawurlencode($slug)) ?>">
        <strong><?= e($title) ?></strong>
        <span><?= e($welcome) ?></span>
      </a>
    <?php endforeach; ?>
  </div>
</div>
<?php
page_foot();
