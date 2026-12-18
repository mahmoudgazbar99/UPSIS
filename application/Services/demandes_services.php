<?php
declare(strict_types=1);

require_once app_path('layout.php');
require_once app_path('support/service_accounts.php');
require_once app_path('support/mission_demandes.php');
require_login();
$catalogue = service_account_catalog();
if (!is_service() || current_service_id() < 1 || !isset(MissionDemandes::internes($catalogue)[current_service_slug()])) {
    http_response_code(403);
    exit('Accès réservé aux comptes des services internes.');
}

$url = 'demandes_services.php?embed=1';
$onglets = ['demandes' => 'Demandes', 'reception' => 'Notifications', 'archives' => 'Archives', 'envois' => 'Historique de diffusion'];
$onglet = (string) ($_GET['vue'] ?? '');
$onglet = isset($onglets[$onglet]) ? $onglet : 'demandes';
$ref = (string) ($_GET['ref'] ?? '');
$actionUrl = $url . '&vue=' . rawurlencode($onglet);
$erreur = '';
$pret = false;
$detail = null;
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($post) {
    verify_csrf();
}
try {
    $bureau = new MissionDemandes(db(), current_service_slug(), current_service_id(), $catalogue);
    $bureau->installer();
    if ($post) {
        try {
            $numero = $bureau->enregistrer($_POST, $_FILES['piece'] ?? null);
            $destination = match ($_POST['action'] ?? '') {
                'diffuser' => $url . '&vue=envois',
                'archiver', 'lire' => $actionUrl,
                'traiter' => ($_POST['etat'] ?? '') === 'forwarded' ? $url : $url . '&ref=' . rawurlencode($numero),
                default => $url . '&ref=' . rawurlencode($numero),
            };
            flash('success', 'Opération enregistrée : ' . $numero);
            header('Location: ' . $destination, true, 303);
            exit;
        } catch (DomainException $e) {
            $erreur = $e->getMessage();
        }
    }
    if (isset($_GET['piece'])) {
        $pdf = $bureau->demande($ref, true)['piece'];
        if (!$pdf) {
            throw new DomainException('Pièce indisponible.');
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="demande.pdf"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        echo base64_decode($pdf, true);
        exit;
    }
    $annuaire = $bureau->annuaire();
    $actifs = array_intersect_key($bureau->destinations, array_flip(array_column($annuaire, 'service_slug')));
    $autres = array_diff_key($actifs, [$bureau->slug => true]);
    if ($onglet === 'demandes') {
        $demandes = $bureau->demandes();
        if ($ref !== '') {
            $detail = $bureau->demande($ref);
        }
    } else {
        $notifications = $bureau->notifications($onglet === 'envois');
        if ($onglet !== 'envois') {
            $notifications = array_filter($notifications, fn($n) => ($n['archivage'] !== null) === ($onglet === 'archives'));
        }
    }
    $pret = true;
} catch (DomainException $e) {
    http_response_code(403);
    $erreur = $e->getMessage();
} catch (Throwable $e) {
    http_response_code(503);
    $erreur = 'Le registre est indisponible. Veuillez réessayer.';
}

function mission_demande_champs(string $action, string $ref = ''): void
{
    echo '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
    echo '<input type="hidden" name="action" value="' . e($action) . '">';
    echo '<input type="hidden" name="ref" value="' . e($ref) . '">';
}

function mission_demande_date(?string $date): string
{
    return $date ? (new DateTimeImmutable($date, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Africa/Tunis'))->format('d/m/Y H:i') : '—';
}

page_head('Demandes et notifications', 'home', 'assets/institutional-services.css?v=2');
?>
<div class="service-desk text-break">
  <h1 class="h3">Demandes et notifications</h1>
  <nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Demandes et notifications">
    <?php foreach ($onglets as $cle => $titre): ?>
      <a class="btn <?= $cle === $onglet ? 'btn-primary' : 'btn-outline-secondary' ?>" href="<?= e($url . '&vue=' . $cle) ?>"><?= e($titre) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php if ($erreur): ?><p class="service-desk-notice" role="alert"><?= e($erreur) ?></p><?php endif; ?>
  <?php if ($pret): ?>
    <p><?= e($bureau->nom) ?> · <?= e($bureau->services[$bureau->slug]) ?></p>
    <p class="text-secondary">Une notification ou un état de suivi ne remplace pas une décision officielle. La transmission ne délègue aucun pouvoir.</p>
    <?php if ($onglet === 'demandes'): ?>
      <?php if ($detail): ?>
        <article class="app-card p-3 mb-3">
          <h2 class="h5"><?= e($detail['objet']) ?> · <?= e(MissionDemandes::ETATS[$detail['etat']]) ?></h2>
          <p><?= e($ref) ?> · <?= e($detail['categorie']) ?> · Priorité : <?= e($detail['priorite']) ?></p>
          <p><?= e($detail['nom']) ?> (compte <?= (int) $detail['auteur'] ?>) · <?= e($bureau->services[$detail['origine']]) ?> → <?= e($bureau->services[$detail['cible']]) ?></p>
          <p>Soumission : <?= mission_demande_date($detail['soumission']) ?> · Clôture : <?= mission_demande_date($detail['cloture']) ?></p>
          <p><?= nl2br(e($detail['description'])) ?></p>
          <?php if ($detail['jointe']): ?><a href="<?= e($url . '&ref=' . $ref . '&piece=1') ?>">Télécharger la pièce jointe (PDF)</a><?php endif; ?>
          <h3 class="h6 mt-3">Historique et réponses</h3>
          <ol>
            <?php foreach ($detail['historique'] as $evt): ?>
              <li><?= mission_demande_date($evt['moment']) ?> · <?= e($bureau->services[$evt['origine']]) ?> (compte <?= (int) $evt['auteur'] ?>)
                · <?= e(MissionDemandes::ETATS[$evt['etat']]) ?> → <?= e($bureau->services[$evt['cible']]) ?>
                <p><?= nl2br(e($evt['reponse'])) ?></p>
              </li>
            <?php endforeach; ?>
          </ol>
          <?php if ($suite = $bureau->transitions($detail)): ?>
            <form method="post" action="<?= e($actionUrl) ?>" class="service-desk-form">
              <?php mission_demande_champs('traiter', $ref); ?>
              <input type="hidden" name="revision" value="<?= (int) $detail['revision'] ?>">
              <label>Nouvel état<select name="etat" class="form-select" required>
                <option value="">Choisir</option>
                <?php foreach ($suite as $etat): ?><option value="<?= e($etat) ?>"><?= e(MissionDemandes::ETATS[$etat]) ?></option><?php endforeach; ?>
              </select></label>
              <?php if (in_array('forwarded', $suite, true)): ?>
                <label>Service suivant (transmission uniquement)<select name="cible" class="form-select">
                  <option value="">Choisir</option>
                  <?php foreach ($autres as $slug => $titre): if ($slug === $detail['origine']) continue; ?>
                    <option value="<?= e($slug) ?>"><?= e($titre) ?></option>
                  <?php endforeach; ?>
                </select></label>
              <?php endif; ?>
              <?php if (in_array('accepted', $suite, true)): ?>
                <label>Référence de la décision externe (obligatoire pour validation ou refus)<input class="form-control" name="decision" maxlength="120"></label>
              <?php endif; ?>
              <?php if ($detail['etat'] !== 'draft'): ?>
                <label>Réponse, complément ou motif (obligatoire pour attente, reprise après attente, transmission, décision et clôture)
                  <textarea name="reponse" class="form-control" maxlength="3000"></textarea>
                </label>
              <?php endif; ?>
              <button class="btn btn-primary">Enregistrer le suivi</button>
            </form>
          <?php endif; ?>
        </article>
      <?php else: ?>
        <details class="app-card p-3 mb-3" <?= $erreur ? 'open' : '' ?>>
          <summary>Nouvelle demande · <?= e($bureau->categorie()) ?></summary>
          <form method="post" action="<?= e($actionUrl) ?>" enctype="multipart/form-data" class="service-desk-form">
            <?php mission_demande_champs('creer'); ?>
            <label>Service destinataire<select class="form-select" name="cible" required>
              <option value="">Choisir</option>
              <?php foreach ($autres as $slug => $titre): ?><option value="<?= e($slug) ?>"><?= e($titre) ?></option><?php endforeach; ?>
            </select></label>
            <label>Objet<input class="form-control" name="objet" required maxlength="160"></label>
            <label>Description<textarea class="form-control" name="description" rows="4" required maxlength="5000"></textarea></label>
            <label>Pièce jointe (PDF, 2 Mo maximum)<input class="form-control" type="file" name="piece" accept="application/pdf"></label>
            <label>Priorité<select class="form-select" name="priorite">
              <?php foreach (MissionDemandes::PRIORITES as $prio): ?><option><?= e($prio) ?></option><?php endforeach; ?>
            </select></label>
            <div><button class="btn btn-outline-secondary" name="etat" value="draft">Enregistrer le brouillon</button>
              <button class="btn btn-primary" name="etat" value="sent">Soumettre</button></div>
          </form>
        </details>
      <?php endif; ?>
      <h2 class="h5">Mes demandes et celles reçues par mon service</h2>
      <?php if (!$demandes): ?><p>Aucune demande.</p><?php endif; ?>
      <?php foreach ($demandes as $d): ?>
        <p class="app-card p-3"><a href="<?= e($url . '&ref=' . $d['ref']) ?>"><?= e($d['objet']) ?></a> · <?= e(MissionDemandes::ETATS[$d['etat']]) ?><br>
          <?= e($d['ref']) ?> · <?= mission_demande_date($d['creation']) ?> · <?= e($bureau->services[$d['origine']]) ?> → <?= e($bureau->services[$d['cible']]) ?></p>
      <?php endforeach; ?>
    <?php else: ?>
      <?php if ($onglet === 'reception'): ?>
        <details class="app-card p-3 mb-3" <?= $erreur ? 'open' : '' ?>>
          <summary>Nouvelle notification</summary>
          <form method="post" action="<?= e($actionUrl) ?>" class="service-desk-form">
            <?php mission_demande_champs('diffuser'); ?>
            <label>Type<select name="nature" class="form-select">
              <?php foreach (MissionDemandes::TYPES as $type): ?><option><?= e($type) ?></option><?php endforeach; ?>
            </select></label>
            <label>Destinataires (un ou plusieurs)<select name="destinataires[]" class="form-select" multiple required size="8">
              <optgroup label="Services entiers">
                <?php foreach ($actifs as $slug => $titre): ?><option value="s:<?= e($slug) ?>"><?= e($titre) ?></option><?php endforeach; ?>
              </optgroup>
              <optgroup label="Comptes individuels">
                <?php foreach ($annuaire as $c): ?>
                  <option value="i:<?= (int) $c['id_service'] ?>"><?= e($c['nom']) ?> · <?= e($actifs[$c['service_slug']]) ?> (<?= (int) $c['id_service'] ?>)</option>
                <?php endforeach; ?>
              </optgroup>
            </select></label>
            <label>Objet<input name="objet" class="form-control" required maxlength="160"></label>
            <label>Message<textarea name="contenu" class="form-control" required maxlength="5000"></textarea></label>
            <label>Publication (heure de Tunis, vide pour diffusion immédiate)<input type="datetime-local" class="form-control" name="publication"></label>
            <button class="btn btn-primary">Diffuser</button>
          </form>
        </details>
      <?php endif; ?>
      <?php if (!$notifications): ?><p>Aucune notification.</p><?php endif; ?>
      <?php foreach ($notifications as $n): ?>
        <article class="app-card p-3 mb-3">
          <h2 class="h5"><?= e($n['objet']) ?> · <?= e($n['nature']) ?></h2>
          <p><?= e($bureau->services[$n['origine']]) ?> (compte <?= (int) $n['auteur'] ?>) · Publication : <?= mission_demande_date($n['publication']) ?></p>
          <p><?= nl2br(e($n['contenu'])) ?></p>
          <?php if ($onglet === 'envois'): ?>
            <p><?= e($n['ref']) ?> · Création : <?= mission_demande_date($n['creation']) ?></p>
            <p>Destinataire : <?= e($n['nom']) ?> · <?= e($actifs[$n['cible']] ?? $n['cible']) ?> (compte <?= (int) $n['destinataire'] ?>)</p>
            <p>Lecture : <?= mission_demande_date($n['lecture']) ?> · Archivage : <?= mission_demande_date($n['archivage']) ?></p>
          <?php else: ?>
            <p>Reçue pour <?= e($n['nom']) ?> (compte <?= (int) $n['destinataire'] ?>)</p>
            <?php if (!$n['lecture']): ?>
              <form method="post" action="<?= e($actionUrl) ?>" class="d-inline"><?php mission_demande_champs('lire', $n['ref']); ?><button class="btn btn-sm btn-outline-primary">Marquer comme lue</button></form>
            <?php else: ?>
              <p>Lue le <?= mission_demande_date($n['lecture']) ?></p>
            <?php endif; ?>
            <?php if ($onglet === 'reception' && !$n['archivage']): ?>
              <form method="post" action="<?= e($actionUrl) ?>" class="d-inline"><?php mission_demande_champs('archiver', $n['ref']); ?><button class="btn btn-sm btn-outline-secondary">Archiver</button></form>
            <?php elseif ($n['archivage']): ?>
              <p>Archivée le <?= mission_demande_date($n['archivage']) ?></p>
            <?php endif; ?>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    <?php endif; ?>
  <?php endif; ?>
</div>
<?php
page_foot();
