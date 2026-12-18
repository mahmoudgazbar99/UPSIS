<?php
declare(strict_types=1);

require_once app_path('layout.php');
require_once app_path('support/mission_gouvernance.php');
require_login();
[$slug, $actor] = mission_operator(array_keys(GOV_TITLES));
$deskTitle = (string) (service_account_catalog()[$slug]['title'] ?? GOV_TITLES[$slug]);
$govUrl = 'missions_gouvernance.php?embed=1' . (is_admin() ? '&service=' . rawurlencode($slug) : '');
$GLOBALS['gov_slug'] = $slug;
$GLOBALS['gov_url'] = $govUrl;
header('Cache-Control: private, no-store');
$error = '';
$selected = $_GET['fiche'] ?? '';
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($post) {
    verify_csrf();
}
try {
    $pdo = db();
    gov_ensure($pdo);
    if ($post) {
        try {
            $selected = $_POST['reference'] ?? '';
            if (($_POST['operation'] ?? '') === 'convocation') {
                $rows = gov_rows($pdo, $slug);
                $id = $_POST['membre'] ?? null;
                gov_check(is_string($selected) && isset($rows[$selected]) && is_string($id));
                $letter = gov_invitation($rows[$selected], $id);
                header('Content-Type: text/plain; charset=utf-8');
                header('Content-Disposition: attachment; filename="convocation-' . $selected . '-' . $id . '.txt"');
                echo $letter;
                exit;
            }
            $ref = gov_save($pdo, $slug, $actor, $_POST);
            header('Location: ' . $govUrl . '&fiche=' . rawurlencode($ref) . '#dossier', true, 303);
            exit;
        } catch (DomainException $exception) {
            $error = $exception->getMessage();
        }
    }
    $rows = gov_rows($pdo, $slug);
    $quality = $slug === GOV_DIR ? gov_rows($pdo, $slug, true) : [];
    $origins = $rows;
    if ($slug === GOV_DIR) {
        foreach (gov_rows($pdo, GOV_CON) as $ref => $item) {
            $origins[$ref] = $item;
        }
        foreach ($quality as $ref => $item) {
            $origins[$ref] = $item;
        }
    }
    $record = is_string($selected) ? ($rows[$selected] ?? null) : null;
    if ($record) {
        $history = $pdo->prepare('SELECT revision, statut, auteur, creation, operation FROM mission_gouvernance_revision
            WHERE bureau=? AND reference=? ORDER BY revision DESC');
        $history->execute([$slug, $selected]);
        $versions = $history->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $exception) {
    $error = 'Opération indisponible ou dossier modifié. Actualisez la page avant de réessayer.';
    $rows = null;
}

page_head($deskTitle, 'home', 'assets/institutional-services.css?v=2');
?>
<div class="service-desk text-break">
  <h1 class="h3"><?= e($deskTitle) ?></h1>
  <?php if ($error !== ''): ?><p class="service-desk-notice" role="alert"><?= e($error) ?></p><?php endif ?>
  <?php if ($rows !== null): ?>
    <p class="text-secondary">Ouvrez une fiche pour poursuivre son traitement ou consulter son historique.</p>
    <?php foreach (['indicateur' => 'Créer un indicateur', 'reunion' => 'Programmer une réunion', 'action' => 'Affecter une action'] as $type => $label):
        if ($type === 'indicateur' && $slug !== GOV_QUA) {
            continue;
        } ?>
      <details class="app-card p-3 mb-2">
        <summary><?= e($label) ?></summary>
        <?php gov_form($type, $label, [], $type === 'action' ? $origins : $rows); ?>
      </details>
    <?php endforeach ?>
    <h2 class="h5 mt-4">Registre du service (<?= count($rows) ?>)</h2>
    <?php if (!$rows): ?><p>Aucune fiche enregistrée.</p><?php endif ?>
    <div class="list-group mb-3">
    <?php foreach ($rows as $item): $info = $item['data']; ?>
      <a class="list-group-item list-group-item-action" href="<?= e($govUrl) ?>&amp;fiche=<?= e($item['reference']) ?>#dossier">
        <strong><?= e($item['reference'] . ' · ' . $info['titre']) ?></strong>
        — <?= e($item['statut']) ?>
        <?php if ($item['nature'] === 'action'): ?>
          · <?= e($info['responsable'] . ' · ' . $info['echeance']) ?>
          <?php if ($item['statut'] !== 'Clôturée' && $info['echeance'] < date('Y-m-d')): ?><strong class="text-danger">En retard</strong><?php endif ?>
        <?php elseif ($item['nature'] === 'reunion'): ?>
          · <?= e(str_replace('T', ' ', $info['date'])) ?>
        <?php endif ?>
      </a>
    <?php endforeach ?>
    </div>
    <?php if ($record): $d = $record['data']; $status = $record['statut']; ?>
      <section class="app-card p-3 mb-3" id="dossier">
        <h2 class="h5"><?= e($selected . ' · ' . $d['titre']) ?></h2>
        <p><strong><?= e($status) ?></strong> · Version <?= (int) $record['revision'] ?></p>
        <?php foreach (GOV_FIELDS[$record['nature']] + ['origine' => 'Fiche d’origine', 'preuve' => 'Preuve', 'controle' => 'Vérification', 'texte' => 'Procès-verbal'] as $key => $label):
            if ($key === 'titre' || ($d[$key] ?? '') === '') {
                continue;
            } ?>
          <p><strong><?= e($label) ?> :</strong> <?= nl2br(e($d[$key])) ?></p>
        <?php endforeach ?>
        <?php
        if ($record['nature'] === 'indicateur') {
            gov_measures($d);
            if (in_array($status, ['À renseigner', 'Publié', 'Provisoire'], true)) {
                gov_form('mesure', $status === 'Provisoire' ? 'Corriger la mesure' : 'Ajouter une mesure', $record);
            }
        } elseif ($record['nature'] === 'reunion') {
            gov_participants($record);
        }
        $steps = [
            'Provisoire' => ['controler' => 'Vérifier la mesure'],
            'Vérifié' => ['valider' => 'Valider la mesure'],
            'Validé' => ['publier' => 'Publier pour la Direction'],
            'Prévue' => ['membre' => 'Ajouter un membre', 'confirmer' => 'Valider la liste et l’ordre du jour'],
            'Convoquée' => ['tenir' => 'Enregistrer les présences'],
            'Tenue' => ['pv' => 'Préparer le procès-verbal'],
            'Projet de PV' => ['pv' => 'Modifier le projet', 'soumettre' => 'Soumettre à vérification'],
            'PV en vérification' => ['corriger' => 'Renvoyer en rédaction', 'valider' => 'Valider définitivement le PV'],
            'PV validé' => ['archiver' => 'Archiver la réunion'],
            'Quorum non atteint' => ['archiver' => 'Archiver sans délibération'],
            'Affectée' => ['demarrer' => 'Démarrer'],
            'En cours' => ['realiser' => 'Déclarer la réalisation'],
            'Réalisée' => ['confirmer' => 'Confirmer l’efficacité', 'reprendre' => 'Efficacité non confirmée'],
            'Efficacité non confirmée' => ['demarrer' => 'Reprendre l’action'],
            'Efficacité confirmée' => ['cloturer' => 'Clôturer l’action'],
        ];
        foreach ($steps[$status] ?? [] as $op => $label) {
            gov_form($op, $label, $record);
        }
        ?>
        <details class="mt-3"><summary>Historique des opérations</summary>
          <ol><?php foreach ($versions as $version): ?>
            <li><?= e($version['creation'] . ' · ' . $version['operation'] . ' · ' . $version['statut'] . ' · compte n° ' . $version['auteur']) ?></li>
          <?php endforeach ?></ol>
        </details>
      </section>
    <?php endif ?>
    <?php if ($quality): ?>
      <h2 class="h5">Indicateurs publiés par la cellule qualité</h2>
      <?php foreach ($quality as $indicator): ?>
        <details class="app-card p-3"><summary><?= e($indicator['reference'] . ' · ' . $indicator['data']['titre']) ?></summary>
          <?php gov_measures($indicator['data']); ?>
        </details>
      <?php endforeach ?>
    <?php endif ?>
  <?php endif ?>
</div>
<?php
page_foot();

function gov_measures(array $data): void
{
    echo '<p>Source : ' . e($data['source']) . ' · Calcul : ' . e($data['formule']) . '</p>';
    foreach (array_reverse($data['mesures']) as $m) {
        $gap = $data['cible'] === '' ? '' : ' · Écart à la cible : ' . round((float) $m['valeur'] - (float) $data['cible'], 6);
        echo '<p>' . e($m['periode'] . ' · ' . $m['valeur'] . ' ' . $data['unite'] . $gap . ' · ' . $m['statut'] . ' — ' . $m['analyse']) . '</p>';
    }
}

function gov_participants(array $record): void
{
    echo '<h3 class="h6">Convocations individuelles et présences</h3>';
    echo '<p>Téléchargez chaque convocation, transmettez-la au membre indiqué puis confirmez l’envoi. Aucun courriel automatique.</p>';
    foreach ($record['data']['membres'] as $id => $member) {
        echo '<div class="border-top py-2"><strong>' . e($member['nom'] . ' · ' . $member['fonction'] . ' · ' . $member['email']) . '</strong>';
        if ($record['statut'] !== 'Prévue') {
            gov_form('convocation', 'Télécharger la convocation', $record, [], (string) $id);
            if (isset($member['envoi'])) {
                echo '<p>Envoi déclaré : ' . e($member['envoi'] . ' · ' . $member['canal'] . ' · ' . ($member['presence'] ?? 'Présence à renseigner')) . '</p>';
            } else {
                gov_form('envoi', 'Confirmer l’envoi individuel', $record, [], (string) $id);
            }
        }
        echo '</div>';
    }
    echo '<p>Présents / quorum : ' . (int) ($record['data']['presents'] ?? 0) . ' / ' . (int) $record['data']['quorum'] . '</p>';
}

function gov_form(string $op, string $title, array $record = [], array $catalog = [], string $member = ''): void
{
    $fieldSet = match (true) {
        in_array($op, ['confirmer', 'reprendre'], true) && ($record['nature'] ?? '') === 'action' => 'verifier',
        default => $op,
    };
    $fields = GOV_FIELDS[$fieldSet] ?? [];
    echo '<form class="service-desk-form border rounded p-3 my-2" method="post" action="' . e((string) ($GLOBALS['gov_url'] ?? 'missions_gouvernance.php?embed=1')) . '">';
    echo '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
    echo '<input type="hidden" name="operation" value="' . e($op) . '">';
    if (function_exists('is_admin') && is_admin()) {
        echo '<input type="hidden" name="service" value="' . e((string) ($GLOBALS['gov_slug'] ?? '')) . '">';
    }
    if ($record) {
        echo '<input type="hidden" name="reference" value="' . e($record['reference']) . '">';
        echo '<input type="hidden" name="revision" value="' . e((string) $record['revision']) . '">';
    }
    if ($member !== '') {
        echo '<input type="hidden" name="membre" value="' . e($member) . '">';
    }
    echo '<p class="fw-semibold mb-2">' . e($title) . '</p>';
    if (!$record) {
        echo '<label class="form-label">Référence<input class="form-control" name="reference" required maxlength="48" pattern="[A-Za-z0-9][A-Za-z0-9._-]{0,47}"></label>';
        if ($op === 'action') {
            echo '<label class="form-label">Fiche d’origine (facultatif)<select class="form-select" name="origine"><option value="">Sans lien</option>';
            foreach ($catalog as $item) {
                $usable = $item['nature'] === 'indicateur'
                    || ($item['nature'] === 'reunion' && isset($item['data']['texte'])
                        && in_array($item['statut'], ['PV validé', 'Archivée'], true));
                if ($usable) {
                    echo '<option value="' . e($item['reference']) . '">' . e($item['reference'] . ' · ' . $item['data']['titre']) . '</option>';
                }
            }
            echo '</select></label>';
        }
    }
    foreach ($fields as $name => $label) {
        $type = match ($name) {
            'date' => 'datetime-local',
            'echeance' => 'date',
            'email' => 'email',
            'cible', 'valeur' => 'text',
            default => 'text',
        };
        $tag = in_array($name, ['definition', 'formule', 'ordre', 'documents', 'modalites', 'texte', 'constat', 'resultat', 'analyse', 'preuve', 'controle', 'canal'], true) ? 'textarea' : 'input';
        echo '<label class="form-label">' . e($label);
        if ($tag === 'textarea') {
            echo '<textarea class="form-control" name="' . e($name) . '"' . (in_array($name, ['cible', 'secretaire', 'documents'], true) ? '' : ' required') . ' rows="3"></textarea>';
        } else {
            echo '<input class="form-control" type="' . $type . '" name="' . e($name) . '"'
                . (in_array($name, ['cible', 'secretaire', 'documents'], true) ? '' : ' required')
                . ($name === 'email' ? ' maxlength="200"' : '') . '>';
        }
        echo '</label>';
    }
    if ($op === 'tenir') {
        foreach ($record['data']['membres'] as $id => $person) {
            echo '<label class="form-label">' . e($person['nom']) . '<select class="form-select" name="presence[' . e($id) . ']" required>';
            echo '<option value="">Choisir</option>';
            foreach (GOV_ATTENDANCE as $choice) {
                echo '<option value="' . e($choice) . '">' . e($choice) . '</option>';
            }
            echo '</select></label>';
        }
    }
    echo '<button class="btn btn-primary" type="submit">' . e($title) . '</button></form>';
}
