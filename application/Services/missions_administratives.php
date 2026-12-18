<?php
declare(strict_types=1);

require_once app_path('layout.php');
require_once app_path('support/service_accounts.php');
require_once app_path('support/mission_administrative.php');

[$role, $actor] = mission_operator(array_keys(MissionAdministrative::TITLES));
$deskTitle = (string) (service_account_catalog()[$role]['title'] ?? MissionAdministrative::TITLES[$role]);
$adminUrl = 'missions_administratives.php?embed=1' . (is_admin() ? '&service=' . rawurlencode($role) : '');
$GLOBALS['mission_admin_url'] = $adminUrl;
$GLOBALS['mission_admin_role'] = $role;
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($post) {
    verify_csrf();
}
$error = null;
$ready = false;
try {
    $missions = new MissionAdministrative(db(), $role, $actor);
    $missions->ensure();
    if ($post) {
        try {
            $reference = $missions->handle($_POST);
            header('Location: ' . $adminUrl . '#' . rawurlencode($reference), true, 303);
            exit;
        } catch (DomainException $exception) {
            $error = $exception->getMessage();
        }
    }
    $budgets = $missions->budgets();
    $dossiers = $missions->dossiers();
    $ready = true;
} catch (Throwable $exception) {
    $error = 'Les dossiers ne sont pas accessibles pour le moment. Vérifiez le suivi avant de réessayer.';
}

function mission_form(string $action, string $title, ?array $row = null): void
{
    ?>
    <form class="app-card service-desk-form mb-3" action="<?= e((string) ($GLOBALS['mission_admin_url'] ?? 'missions_administratives.php?embed=1')) ?>" method="post">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="<?= e($action) ?>">
      <?php if (function_exists('is_admin') && is_admin()): ?><input type="hidden" name="service" value="<?= e((string) ($GLOBALS['mission_admin_role'] ?? '')) ?>"><?php endif; ?>
      <?php if ($row): ?>
        <input type="hidden" name="ref" value="<?= e($row['ref']) ?>">
        <input type="hidden" name="revision" value="<?= (int)$row['revision'] ?>">
      <?php else: ?>
        <h2 class="h5"><?= e($title) ?></h2>
      <?php endif; ?>
      <?php if ($action === 'budget'): ?>
        <label>Exercice annuel<input class="form-control" name="exercice" pattern="[0-9]{4}" value="<?= date('Y') ?>" required></label>
        <label>Poste budgétaire<input class="form-control" name="poste" maxlength="120" required></label>
      <?php elseif ($action === 'engager'): ?>
        <label>Référence unique de l’engagement<input class="form-control" name="engagement" maxlength="120" required></label>
        <label>Fournisseur, si connu<input class="form-control" name="fournisseur" maxlength="120"></label>
      <?php endif; ?>
      <?php if ($action === 'budget' || $action === 'engager'): ?>
        <label>Autorité ayant déjà validé<input class="form-control" name="autorite" maxlength="120" required></label>
        <label>Référence de la décision signée<input class="form-control" name="decision" maxlength="120" required></label>
        <label><?= $action === 'budget' ? 'Date de décision' : 'Date d’engagement' ?>
          <input class="form-control" type="date" name="<?= $action === 'budget' ? 'date_decision' : 'date_engagement' ?>" max="<?= date('Y-m-d') ?>" required>
        </label>
      <?php endif; ?>
      <?php if (in_array($action, ['budget', 'engager', 'depense'], true)): ?>
        <label><?= ['budget' => 'Crédit initial disponible', 'engager' => 'Montant autorisé (identique à la demande)', 'depense' => 'Estimation'][$action] ?> en dinars
          <input class="form-control" name="montant" inputmode="decimal" placeholder="0,000" maxlength="16" required>
        </label>
      <?php endif; ?>
      <?php if ($row): ?>
        <label><?= e(match ($action) {
            'demander_piece' => 'Motif et éléments à compléter',
            'completer' => 'Complément ou référence du justificatif',
            'transmettre' => 'Références des pièces transmises et corrections éventuelles',
            'signaler' => 'Anomalie et correction demandée',
            default => 'Observation ou référence de suivi',
        }) ?><textarea class="form-control" name="observation" maxlength="500" required></textarea></label>
      <?php endif; ?>
    <?php
}

page_head($deskTitle, 'home', 'assets/institutional-services.css?v=2');
?>
<div class="service-desk">
  <p><a class="service-desk-back" href="services_institutionnels.php?embed=1">Retour aux services</a></p>
  <h1 class="h3"><?= e($deskTitle) ?></h1>
  <p class="service-desk-lead text-secondary">Le suivi ne vaut ni autorisation ni paiement. Indiquez les références des pièces conservées au dossier, sans détail médical.</p>
  <?php if ($error): ?><p class="service-desk-notice" role="alert"><?= e($error) ?></p><?php endif; ?>
  <?php if ($ready): ?>
    <?php if ($role === MissionAdministrative::FINANCE): ?>
      <?php mission_form('budget', 'Reprendre un poste déjà autorisé'); ?>
        <button class="btn btn-primary">Enregistrer le poste</button>
      </form>
    <?php endif; ?>
    <?php if (in_array($role, [MissionAdministrative::FINANCE, MissionAdministrative::SECRETARIAT], true)): ?>
      <h2 class="h5">Crédits et engagements</h2>
      <?php if (!$budgets): ?><p>Aucun poste enregistré.</p><?php endif; ?>
      <?php foreach ($budgets as $b): ?>
        <section class="app-card p-3 mb-3" id="<?= e($b['ref']) ?>">
          <h3 class="h6"><?= (int)$b['exercice'] ?> · <?= e($b['poste']) ?></h3>
          <p>Crédit : <?= MissionAdministrative::money((int)$b['credit']) ?> · Engagé : <?= MissionAdministrative::money((int)$b['engage']) ?>
            · Disponible : <?= MissionAdministrative::money($b['credit'] - $b['engage']) ?></p>
          <small><?= e($b['ref'] . ' · ' . $b['decision'] . ' · ' . $b['autorite'] . ' · ' . $b['date_decision']) ?></small>
        </section>
      <?php endforeach; ?>
    <?php endif; ?>
    <?php if ($role === MissionAdministrative::PERSONNEL): ?>
      <?php mission_form('conge', 'Demander un congé'); ?>
        <label>Type<select class="form-select" name="objet" required>
          <?php foreach (MissionAdministrative::LEAVES as $type): ?><option><?= e($type) ?></option><?php endforeach; ?>
        </select></label>
        <label>Début<input class="form-control" name="debut" type="date" required></label>
        <label>Fin incluse<input class="form-control" name="fin" type="date" required></label>
        <label>Motif ou observations, si nécessaire<textarea class="form-control" name="details" maxlength="1000"></textarea></label>
        <label>Référence du justificatif, si nécessaire<input class="form-control" name="piece" maxlength="120"></label>
        <button class="btn btn-primary">Déposer ma demande</button>
      </form>
    <?php elseif ($role === MissionAdministrative::HUMAN): ?>
      <?php if (!$budgets): ?>
        <p class="service-desk-notice">Pour demander une dépense, attendez l’enregistrement d’un poste par le service Administration et finances.</p>
      <?php else: ?>
        <?php mission_form('depense', 'Demander une dépense pour les ressources humaines'); ?>
          <label>Poste proposé<select name="budget" class="form-select" required>
            <?php foreach ($budgets as $b): ?><option value="<?= e($b['ref']) ?>"><?= e($b['exercice'] . ' · ' . $b['poste']) ?></option><?php endforeach; ?>
          </select></label>
          <label>Nature du besoin<input class="form-control" name="objet" maxlength="120" required></label>
          <label>Description, quantité et justification<textarea class="form-control" name="details" maxlength="1000" required></textarea></label>
          <label>Urgence<select name="urgence" class="form-select"><option>Normale</option><option>Urgente</option></select></label>
          <label>Référence des justificatifs et avis<input class="form-control" name="piece" maxlength="120" required></label>
          <button class="btn btn-primary">Soumettre aux finances</button>
        </form>
      <?php endif; ?>
    <?php endif; ?>
    <h2 class="h5"><?= $role === MissionAdministrative::PERSONNEL ? 'Mes demandes' : 'Suivi des dossiers' ?></h2>
    <?php if (!$dossiers): ?><p>Aucun dossier à afficher.</p><?php endif; ?>
    <?php foreach ($dossiers as $row): ?>
      <article id="<?= e($row['ref']) ?>" class="app-card mb-3 p-3 text-break">
        <h3 class="h5"><?= e($row['objet']) ?> · <?= e(MissionAdministrative::STATES[$row['etat']]) ?></h3>
        <p class="text-secondary"><?= e($row['ref'] . ' · ' . $row['cree'] . ' · ' . MissionAdministrative::TITLES[$row['origine']]) ?> · Compte n° <?= (int)$row['auteur'] ?></p>
        <?php if ($row['budget'] === null): ?>
          <p>Du <?= e($row['debut']) ?> au <?= e($row['fin']) ?> · <?= (new DateTimeImmutable($row['debut']))->diff(new DateTimeImmutable($row['fin']))->days + 1 ?> jour(s) calendaires</p>
        <?php else: ?>
          <p><?= e($row['exercice'] . ' · ' . $row['poste'] . ' · ' . $row['urgence']) ?> · <?= MissionAdministrative::money((int)$row['montant']) ?></p>
          <?php if (isset($row['engagement'])): ?>
            <p>Engagement : <?= e(implode(' · ', [$row['engagement'], $row['date_engagement'], $row['decision'], $row['autorite'], $row['fournisseur']])) ?></p>
          <?php endif; ?>
        <?php endif; ?>
        <p><?= e($row['details']) ?></p>
        <?php if ($row['piece'] !== ''): ?><p>Pièces : <?= e($row['piece']) ?></p><?php endif; ?>
        <?php if ($row['history']): ?>
          <details class="mb-2" open>
            <summary>Historique et observations</summary>
            <ol><?php foreach ($row['history'] as $event): ?>
              <li><?= e($event['cree'] . ' · ' . MissionAdministrative::TITLES[$event['bureau']] . ' · ' . MissionAdministrative::STATES[$event['etat']] . ' : ' . $event['observation']) ?></li>
            <?php endforeach; ?></ol>
          </details>
        <?php endif; ?>
        <?php foreach ($missions->actions($row) as $action => $label): ?>
          <details class="mb-2"><summary><?= e($label) ?></summary>
            <?php mission_form($action, $label, $row); ?>
              <button class="btn btn-primary"><?= e($label) ?></button>
            </form>
          </details>
        <?php endforeach; ?>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
<?php page_foot(); ?>
