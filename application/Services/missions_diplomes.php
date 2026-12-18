<?php
declare(strict_types=1);

require_once app_path('layout.php');
require_once app_path('support/service_accounts.php');
require_once app_path('support/mission_diplome.php');

require_login();
[$slug, $id] = mission_operator([DIPLOME_PERSONNEL, DIPLOME_BUREAU]);
$staff = $slug === DIPLOME_BUREAU;
$preview = is_admin() && !$staff;
$pageUrl = 'missions_diplomes.php?embed=1' . (is_admin() ? '&service=' . rawurlencode($slug) : '');
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($post) {
    verify_csrf();
}
$error = '';
$data = null;
try {
    $pdo = db();
    mission_diplome_ensure($pdo);
    if ($post) {
        try {
            if ($preview) {
                throw new InvalidArgumentException('L’administrateur consulte cet espace. Le diplôme utilise son compte personnel.');
            }
            $message = mission_diplome_save($pdo, $slug, $id, $_POST);
            audit_record('compte', 'diplome_' . $_POST['action'], 'Espace diplômés · compte ' . $id . ' : ' . $message);
            flash('success', $message);
            header('Location: ' . $pageUrl, true, 303);
            exit;
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        }
    }
    $data = mission_diplome_data($pdo, $slug, $id);
} catch (Throwable $exception) {
    $error = 'L’espace des diplômés est temporairement indisponible.';
}

function mission_diplome_fields(string $action): void
{
    ?>
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="action" value="<?= e($action) ?>">
    <?php if (is_admin()): ?><input type="hidden" name="service" value="<?= e($GLOBALS['diplome_slug'] ?? '') ?>"><?php endif; ?>
    <?php
}

$GLOBALS['diplome_slug'] = $slug;
$title = $staff ? 'Bureau des diplômés et anciens étudiants' : 'Espace diplômés et anciens étudiants';
page_head($title, 'home', 'assets/institutional-services.css?v=2');
?>
<div class="service-desk">
  <h1 class="h3"><?= e($title) ?></h1>
  <?php if ($error !== ''): ?><p class="service-desk-notice" role="alert"><?= e($error) ?></p><?php endif; ?>
  <?php if ($data !== null): ?>
    <?php if ($preview): ?>
      <p class="text-secondary">Consultation administrateur. Le profil, l’enquête et les propositions restent sur le compte personnel du diplômé.</p>
    <?php elseif (!$staff): $profile = $data['profil']; ?>
      <form class="app-card service-desk-form" method="post" action="<?= e($pageUrl) ?>">
        <?php mission_diplome_fields('profil'); ?>
        <h2 class="h5">Mon profil · <?= empty($profile['visible']) ? 'Privé' : 'Visible dans l’annuaire' ?></h2>
        <label>Nom et prénom<input class="form-control" required name="nom" maxlength="120" value="<?= e($profile['nom'] ?? '') ?>"></label>
        <label>Année du diplôme<input class="form-control" required type="number" name="promotion" min="1900" max="<?= date('Y') ?>" value="<?= e((string) ($profile['promotion'] ?? '')) ?>"></label>
        <label>Courriel<input class="form-control" required type="email" name="email" maxlength="254" value="<?= e($profile['email'] ?? '') ?>"></label>
        <label class="d-flex align-items-center">
          <input type="checkbox" name="visible" value="1" <?= !empty($profile['visible']) ? 'checked' : '' ?>>
          J’accepte de partager mon nom, ma promotion et mon courriel avec les diplômés connectés et leur bureau.
        </label>
        <small>Participation facultative. Pour quitter l’annuaire, décochez la case et enregistrez. Votre profil restera privé.</small>
        <button class="btn btn-primary">Enregistrer mon profil</button>
      </form>
    <?php endif; ?>

    <section class="service-desk-list">
      <h2 class="h5">Actualités et opportunités professionnelles</h2>
      <?php if (!$data['annonces']): ?><p>Aucune annonce pour le moment.</p><?php endif; ?>
      <?php foreach ($data['annonces'] as $item): ?>
        <article class="app-card service-fiche text-break">
          <small><?= e($item['rubrique']) ?><?= !$item['publiee'] ? ' · En attente de validation' : '' ?></small>
          <h3><?= e($item['titre']) ?></h3>
          <p><?= nl2br(e($item['contenu'])) ?></p>
          <?php if ($staff): ?>
            <form method="post" action="<?= e($pageUrl) ?>">
              <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
              <?php if (is_admin()): ?><input type="hidden" name="service" value="<?= e($slug) ?>"><?php endif; ?>
              <input type="hidden" name="reference_annonce" value="<?= e($item['reference_annonce']) ?>">
              <?php if (!$item['publiee']): ?><button class="btn btn-primary" name="action" value="publier">Publier</button><?php endif; ?>
              <button class="btn btn-outline-danger" name="action" value="retirer"><?= $item['publiee'] ? 'Retirer' : 'Refuser' ?></button>
            </form>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </section>
    <?php if (!$preview): ?>
    <form class="app-card service-desk-form" method="post" action="<?= e($pageUrl) ?>">
      <?php mission_diplome_fields('annonce'); ?>
      <h2 class="h5"><?= $staff ? 'Diffuser une annonce' : 'Proposer une annonce au bureau' ?></h2>
      <label>Rubrique<select class="form-select" name="rubrique">
        <?php foreach (DIPLOME_RUBRIQUES as $category): ?><option><?= e($category) ?></option><?php endforeach; ?>
      </select></label>
      <label>Titre<input class="form-control" name="titre" required maxlength="140"></label>
      <label>Description et modalités de participation<textarea class="form-control" name="contenu" rows="4" required maxlength="2000"></textarea></label>
      <small>Le texte publié sera visible par les diplômés connectés. Indiquez uniquement des coordonnées destinées à être partagées.</small>
      <button class="btn btn-primary"><?= $staff ? 'Publier' : 'Transmettre pour validation' ?></button>
    </form>
    <?php endif; ?>

    <section class="app-card service-fiche">
      <h2 class="h5">Enquête sur le devenir des diplômés</h2>
      <?php if ($staff): ?>
        <?php if (!$data['resultats']): ?><p>Aucune réponse pour le moment.</p><?php endif; ?>
        <?php foreach ($data['resultats'] as $status => $total): ?><p><?= e($status) ?> : <?= (int) $total ?></p><?php endforeach; ?>
      <?php elseif ($preview): ?>
        <p>Les réponses restent privées sur le compte du diplômé. Le bureau n’en voit que les totaux.</p>
      <?php else: ?>
        <form class="service-desk-form" method="post" action="<?= e($pageUrl) ?>">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <label>Quelle est votre situation actuelle ?
            <select class="form-select" name="situation" required>
              <option value="">Choisir une réponse</option>
              <?php foreach (DIPLOME_SITUATIONS as $status): ?>
                <option <?= $data['reponse'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <small>Réponse facultative liée à votre compte, indépendante de l’annuaire. Seuls les totaux sont affichés au bureau.</small>
          <button class="btn btn-primary" name="action" value="enquete">Enregistrer ma réponse</button>
          <?php if ($data['reponse'] !== ''): ?><button class="btn btn-outline-secondary" name="action" value="retirer_reponse" formnovalidate>Retirer ma réponse</button><?php endif; ?>
        </form>
      <?php endif; ?>
    </section>
    <section class="app-card service-fiche">
      <h2 class="h5">Annuaire des diplômés volontaires</h2>
      <?php if (!$data['annuaire']): ?><p>Aucune inscription pour le moment.</p><?php endif; ?>
      <?php foreach ($data['annuaire'] as $person): ?>
        <p class="text-break"><?= e($person['nom']) ?> · Promotion <?= (int) $person['promotion'] ?> · <?= e($person['email']) ?></p>
      <?php endforeach; ?>
    </section>
  <?php endif; ?>
</div>
<?php page_foot(); ?>
