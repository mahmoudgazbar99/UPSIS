<?php
declare(strict_types=1);

require_once app_path('layout.php');
require_once app_path('support/institutional_services.php');
require_once app_path('support/cdc_store.php');
$slug = (string) ($_GET['service'] ?? $_POST['service'] ?? '');
require_service_desk($slug);
if ($slug === 'candidats-et-futurs-etudiants') {
    header('Location: admissions.php?embed=1');
    exit;
}
$service = institutional_service($slug);
if ($service === null) {
    http_response_code(404);
    page_head('Service introuvable', 'home', 'assets/institutional-services.css?v=2');
    echo '<div class="service-desk"><h1 class="h3">Ce bureau n’existe pas.</h1><p><a href="services_institutionnels.php?embed=1">Retour aux services</a></p></div>';
    page_foot();
    exit;
}

$errors = [];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    verify_csrf();
    try {
        $errors = cdc_store_handle($slug, $_POST);
    } catch (Throwable $exception) {
        $errors = ['service' => 'L’opération n’a pas pu être enregistrée.'];
    }
    if ($errors === [] && !headers_sent()) {
        flash('success', 'L’opération a été enregistrée.');
        header('Location: operations_metier.php?embed=1&service=' . rawurlencode($slug));
        exit;
    }
}

$rows = [];
$ready = true;
try {
    $rows = cdc_store_rows($slug);
} catch (Throwable $exception) {
    $ready = false;
}

page_head($service['title'], 'home', 'assets/institutional-services.css?v=2');
?>
<div class="service-desk">
  <p class="mb-2"><a class="service-desk-back" href="services_institutionnels.php?embed=1">Tous les services</a></p>
  <p class="eyebrow mb-1">Opération</p>
  <h1 class="h3 mb-2"><?= e($service['title']) ?></h1>
  <p class="text-secondary service-desk-lead"><?= e($service['welcome']) ?></p>
  <?php if ($errors !== []): ?>
    <div class="service-desk-notice" role="alert">
      <ul class="mb-0"><?php foreach ($errors as $message): ?><li><?= e((string) $message) ?></li><?php endforeach; ?></ul>
    </div>
  <?php endif; ?>
  <?php if (!$ready): ?>
    <p class="service-desk-notice" role="status">Les enregistrements ne sont pas joignables pour le moment.</p>
  <?php else: ?>
    <?php cdc_operation_form($slug, $rows); ?>
    <?php cdc_operation_list($slug, $rows); ?>
  <?php endif; ?>
</div>
<?php
page_foot();

function cdc_operation_open(string $slug, string $action, string $title): void
{
    echo '<form class="app-card service-desk-form" method="post" action="operations_metier.php?embed=1&amp;service=' . e(rawurlencode($slug)) . '">';
    echo '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
    echo '<input type="hidden" name="service" value="' . e($slug) . '">';
    echo '<input type="hidden" name="action" value="' . e($action) . '">';
    echo '<h2 class="h5">' . e($title) . '</h2>';
}

function cdc_operation_close(): void
{
    echo '<button class="btn btn-primary" type="submit">Enregistrer</button></form>';
}

function cdc_operation_options(array $rows, string $idKey, string $label): void
{
    if ($rows === []) {
        echo '<p class="service-desk-empty">Enregistrez d’abord un élément, puis vous pourrez l’utiliser ici.</p>';
        return;
    }
    echo '<label>' . e($label) . '<select class="form-select" name="' . e($idKey) . '">';
    foreach ($rows as $row) {
        $id = (int) ($row[$idKey] ?? 0);
        if ($id <= 0) {
            continue;
        }
        if (isset($row['prenom'])) {
            $text = trim((string) $row['prenom'] . ' ' . (string) $row['nom'] . ' · ' . (string) ($row['fonction'] ?? ''));
        } elseif (isset($row['code'])) {
            $text = (string) $row['code'] . ' · ' . (string) $row['nom'] . ' · ' . (int) $row['quantite'];
        } elseif (isset($row['titre'])) {
            $text = (string) $row['titre'] . ' · ' . (string) ($row['situation'] ?? '');
        } else {
            $text = trim((string) ($row['nom'] ?? '') . ' · ' . (string) ($row['lieu'] ?? '') . ' · ' . (string) ($row['situation'] ?? ''));
        }
        echo '<option value="' . $id . '">' . e(trim($text)) . '</option>';
    }
    echo '</select></label>';
}

function cdc_operation_form(string $slug, array $rows): void
{
    echo '<div class="service-desk-layout">';
    if ($slug === 'ressources-humaines') {
        cdc_operation_open($slug, 'membre', 'Nouvelle personne');
        echo '<label>Nom <input class="form-control" name="nom" required maxlength="80"></label>';
        echo '<label>Prénom <input class="form-control" name="prenom" required maxlength="80"></label>';
        echo '<label>Fonction <input class="form-control" name="fonction" required maxlength="120"></label>';
        echo '<label>Engagement <select class="form-select" name="engagement"><option>Permanent</option><option>Vacataire</option><option>Personnel administratif</option><option>Personnel technique</option></select></label>';
        cdc_operation_close();
        cdc_operation_open($slug, 'conge', 'Congé accepté');
        cdc_operation_options($rows, 'id_membre', 'Personne');
        echo '<label>Début <input class="form-control" type="date" name="date_debut" required></label>';
        echo '<label>Fin <input class="form-control" type="date" name="date_fin" required></label>';
        echo '<label>Motif <input class="form-control" name="motif" required maxlength="255"></label>';
        cdc_operation_close();
        cdc_operation_open($slug, 'contrat', 'Contrat');
        cdc_operation_options($rows, 'id_membre', 'Personne');
        echo '<label>Nature <select class="form-select" name="nature"><option>Permanent</option><option>Vacataire</option><option>Personnel administratif</option><option>Personnel technique</option></select></label>';
        echo '<label>Début <input class="form-control" type="date" name="date_debut" required></label>';
        echo '<label>Fin <input class="form-control" type="date" name="date_fin" required></label>';
        cdc_operation_close();
        cdc_operation_open($slug, 'remuneration', 'Élément de rémunération');
        cdc_operation_options($rows, 'id_membre', 'Personne');
        echo '<label>Libellé <input class="form-control" name="libelle" required maxlength="160"></label>';
        echo '<label>Période <input class="form-control" name="periode" placeholder="2026-09" required maxlength="7"></label>';
        echo '<label>Montant <input class="form-control" name="montant" inputmode="decimal" required></label>';
        cdc_operation_close();
    } elseif ($slug === 'comptabilite') {
        cdc_operation_open($slug, 'ecriture', 'Écriture validée');
        echo '<label>Journal <select class="form-select" name="journal"><option>Journal des achats</option><option>Journal des recettes</option><option>Journal de banque</option><option>Journal de caisse</option></select></label>';
        echo '<label>Libellé <input class="form-control" name="libelle" required maxlength="180"></label>';
        echo '<label>Montant <input class="form-control" name="montant" inputmode="decimal" required></label>';
        echo '<label>Compte débité <input class="form-control" name="compte_debit" required maxlength="80"></label>';
        echo '<label>Compte crédité <input class="form-control" name="compte_credit" required maxlength="80"></label>';
        echo '<p class="text-secondary mb-0">Le débit et le crédit portent le même montant. Une écriture validée ne se réécrit pas.</p>';
        cdc_operation_close();
    } elseif ($slug === 'gestion-du-magasin') {
        cdc_operation_open($slug, 'article', 'Nouvel article');
        echo '<label>Code <input class="form-control" name="code" required maxlength="40"></label>';
        echo '<label>Nom <input class="form-control" name="nom" required maxlength="160"></label>';
        echo '<label>Unité <input class="form-control" name="unite" value="unité" maxlength="20"></label>';
        echo '<label>Seuil d’alerte <input class="form-control" type="number" min="0" name="seuil" value="0"></label>';
        cdc_operation_close();
        cdc_operation_open($slug, 'mouvement', 'Mouvement');
        cdc_operation_options($rows, 'id_article', 'Article');
        echo '<label>Nature <select class="form-select" name="nature"><option>Entrée</option><option>Sortie</option><option>Retour</option></select></label>';
        echo '<label>Quantité <input class="form-control" type="number" min="1" name="quantite" required></label>';
        echo '<label>Bénéficiaire <input class="form-control" name="beneficiaire" maxlength="160"></label>';
        cdc_operation_close();
        cdc_operation_open($slug, 'inventaire', 'Inventaire');
        cdc_operation_options($rows, 'id_article', 'Article');
        echo '<label>Quantité comptée <input class="form-control" type="number" min="0" name="quantite_comptee" required></label>';
        echo '<label>Motif de l’écart <input class="form-control" name="motif" maxlength="500"></label>';
        cdc_operation_close();
    } elseif ($slug === 'laboratoires-et-equipements') {
        cdc_operation_open($slug, 'equipement', 'Nouvel équipement');
        echo '<label>Nom <input class="form-control" name="nom" required maxlength="160"></label>';
        echo '<label>Lieu <input class="form-control" name="lieu" required maxlength="120"></label>';
        cdc_operation_close();
        cdc_operation_open($slug, 'reservation', 'Réservation');
        cdc_operation_options($rows, 'id_equipement', 'Équipement');
        echo '<label>Début <input class="form-control" type="datetime-local" name="debut" required></label>';
        echo '<label>Fin <input class="form-control" type="datetime-local" name="fin" required></label>';
        echo '<label>Motif <input class="form-control" name="motif" maxlength="255"></label>';
        cdc_operation_close();
    } elseif ($slug === 'service-technique-et-maintenance') {
        cdc_operation_open($slug, 'intervention', 'Demande d’intervention');
        echo '<label>Lieu <input class="form-control" name="lieu" required maxlength="160"></label>';
        echo '<label>Domaine <select class="form-select" name="domaine"><option>Bâtiment</option><option>Électricité</option><option>Climatisation</option><option>Équipement</option></select></label>';
        echo '<label>Demande <textarea class="form-control" name="demande" required maxlength="500"></textarea></label>';
        echo '<label>Situation <select class="form-select" name="situation"><option>Signalée</option><option>Planifiée</option><option>Réalisée</option></select></label>';
        echo '<label>Rapport <textarea class="form-control" name="rapport" maxlength="1000"></textarea></label>';
        cdc_operation_close();
    } elseif ($slug === 'bibliotheque-et-ressources-numeriques') {
        cdc_operation_open($slug, 'document', 'Nouveau document');
        echo '<label>Titre <input class="form-control" name="titre" required maxlength="180"></label>';
        echo '<label>Auteur <input class="form-control" name="auteur" maxlength="160"></label>';
        echo '<label>Type <select class="form-select" name="type_document"><option>Ouvrage</option><option>Revue</option><option>Ressource numérique</option></select></label>';
        cdc_operation_close();
        cdc_operation_open($slug, 'pret', 'Prêt');
        cdc_operation_options($rows, 'id_document', 'Document');
        echo '<label>Lecteur <input class="form-control" name="lecteur" required maxlength="160"></label>';
        cdc_operation_close();
        cdc_operation_open($slug, 'retour', 'Retour');
        cdc_operation_options($rows, 'id_document', 'Document');
        cdc_operation_close();
        cdc_operation_open($slug, 'reservation', 'Réservation');
        cdc_operation_options($rows, 'id_document', 'Document');
        echo '<label>Lecteur <input class="form-control" name="lecteur" required maxlength="160"></label>';
        cdc_operation_close();
        cdc_operation_open($slug, 'licence', 'Ressource numérique');
        echo '<label>Titre <input class="form-control" name="titre" required maxlength="180"></label>';
        echo '<label>Début de licence <input class="form-control" type="date" name="debut" required></label>';
        echo '<label>Fin de licence <input class="form-control" type="date" name="fin" required></label>';
        cdc_operation_close();
    } elseif ($slug === 'informatique-et-systemes-dinformation') {
        cdc_operation_open($slug, 'incident', 'Demande ou incident');
        echo '<label>Sujet <input class="form-control" name="sujet" required maxlength="180"></label>';
        echo '<label>Système <input class="form-control" name="systeme" maxlength="120"></label>';
        echo '<label>Nature <select class="form-select" name="nature"><option>Assistance</option><option>Incident</option><option>Compte utilisateur</option></select></label>';
        echo '<label>Situation <select class="form-select" name="situation"><option>Ouvert</option><option>En cours</option><option>Résolu</option></select></label>';
        echo '<label>Résolution <textarea class="form-control" name="resolution" maxlength="1000"></textarea></label>';
        cdc_operation_close();
    } elseif ($slug === 'qualite-evaluation-et-amelioration-continue') {
        cdc_operation_open($slug, 'qualite', 'Action ou indicateur');
        echo '<label>Sujet <input class="form-control" name="sujet" required maxlength="180"></label>';
        echo '<label>Domaine <input class="form-control" name="domaine" maxlength="120"></label>';
        echo '<label>Nature <select class="form-select" name="nature"><option>Indicateur</option><option>Audit</option><option>Action d’amélioration</option></select></label>';
        echo '<label>Échéance <input class="form-control" type="date" name="echeance" required></label>';
        echo '<label>Situation <select class="form-select" name="situation"><option>Ouvert</option><option>En suivi</option><option>Clôturé</option></select></label>';
        cdc_operation_close();
        cdc_operation_open($slug, 'dossier', 'Pièce d’accréditation');
        echo '<label>Référence <input class="form-control" name="reference_critere" required maxlength="40"></label>';
        echo '<label>Intitulé <input class="form-control" name="intitule" required maxlength="180"></label>';
        echo '<label>Situation <select class="form-select" name="situation"><option>Disponible</option><option>À actualiser</option><option>Manquante</option></select></label>';
        cdc_operation_close();
    } elseif ($slug === 'direction-gouvernance-et-pilotage') {
        try {
            echo '<p class="service-desk-notice">' . e(cdc_store_direction_summary()) . '</p>';
        } catch (Throwable $exception) {
            echo '<p class="service-desk-notice">Le résumé de la direction n’est pas disponible.</p>';
        }
        cdc_operation_open($slug, 'decision', 'Décision, rapport ou projet');
        echo '<label>Sujet <input class="form-control" name="sujet" required maxlength="180"></label>';
        echo '<label>Portée <input class="form-control" name="portee" maxlength="160"></label>';
        echo '<label>Nature <select class="form-select" name="nature"><option>Décision</option><option>Rapport</option><option>Projet</option></select></label>';
        echo '<label>Situation <select class="form-select" name="situation"><option>À examiner</option><option>En cours</option><option>Validée</option></select></label>';
        echo '<label>Suite attendue <textarea class="form-control" name="suite" maxlength="500"></textarea></label>';
        cdc_operation_close();
    } elseif ($slug === 'diplomes-et-anciens-etudiants') {
        cdc_operation_open($slug, 'ancien', 'Inscription volontaire');
        echo '<label>Nom <input class="form-control" name="nom" required maxlength="160"></label>';
        echo '<label>Promotion <input class="form-control" name="promotion" required pattern="[0-9]{4}" maxlength="4"></label>';
        echo '<label>Adresse électronique <input class="form-control" type="email" name="email" required maxlength="150"></label>';
        echo '<label>Intérêt <select class="form-select" name="interet"><option>Annuaire</option><option>Formation complémentaire</option><option>Offre professionnelle</option></select></label>';
        cdc_operation_close();
    }
    echo '</div>';
}

function cdc_operation_list(string $slug, array $rows): void
{
    echo '<section class="service-desk-list" aria-label="Enregistrements"><h2 class="h5">Déjà enregistré</h2>';
    if ($rows === []) {
        echo '<p class="service-desk-empty">Rien pour le moment.</p></section>';
        return;
    }
    echo '<div class="table-responsive app-card"><table class="table mb-0"><tbody>';
    foreach ($rows as $row) {
        $parts = [];
        foreach ($row as $key => $value) {
            if (str_starts_with((string) $key, 'id_')) {
                continue;
            }
            $parts[] = (string) $value;
        }
        echo '<tr><td>' . e(implode(' · ', array_filter($parts, static fn (string $part): bool => $part !== ''))) . '</td></tr>';
    }
    echo '</tbody></table></div></section>';
}
