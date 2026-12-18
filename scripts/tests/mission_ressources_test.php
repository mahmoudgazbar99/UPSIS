<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/application/support/mission_ressources.php';

function mr_check(bool $ok): void
{
    if (!$ok) {
        throw new RuntimeException('Échec ligne ' . debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['line']);
    }
}

function mr_denied(callable $run): void
{
    try {
        $run();
    } catch (DomainException $exception) {
        return;
    }
    throw new RuntimeException('Une action interdite a été acceptée.');
}

$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE service_user (id_service INTEGER PRIMARY KEY, nom TEXT);
    CREATE TABLE bibliotheque_document (id_document INTEGER PRIMARY KEY, titre TEXT, auteur TEXT, type_document TEXT, situation TEXT);
    CREATE TABLE bibliotheque_pret (id_pret INTEGER PRIMARY KEY, id_document INTEGER, lecteur TEXT, date_pret DATE, date_retour DATE);
    INSERT INTO bibliotheque_document VALUES (1,'Anatomie','A. Martin','Ouvrage','Disponible'),
        (2,'100% santé','B. Paul','Ressource numérique','Disponible'), (3,'Archives','A. Martin','Revue','Archivé');");
mr_schema($db);
mr_schema($db);
mr_check(!mr_access('comptabilite', 1) && !mr_access(MR_READER, 0));
mr_check(count(mr_catalogue($db, 'MARTIN', '', false, 0)) === 1);
mr_check(count(mr_catalogue($db, '%', '', false, 0)) === 1);
$request = ['action' => 'create', 'priorite' => 'Normale', 'description' => 'Besoin pour mon cours'];
$book = ['categorie' => 'Réservation', 'document' => 1] + $request;
mr_denied(fn() => mr_handle($db, MR_READER, 1, ['document' => 2] + $book));
mr_denied(fn() => mr_handle($db, MR_READER, 1, ['document' => 3] + $book));
mr_denied(fn() => mr_handle($db, MR_LIBRARY, 2, $book));
mr_handle($db, MR_READER, 1, $book);
mr_check(mr_requests($db, MR_READER, 7) === [] && mr_requests($db, MR_SUPPORT, 3) === []);
$ticket = mr_requests($db, MR_LIBRARY, 2)[0];
mr_check(mr_actions($ticket, MR_READER, 7) === [] && mr_actions($ticket, MR_SUPPORT, 3) === []);
mr_handle($db, MR_LIBRARY, 2, ['action' => 'reserve', 'demande' => $ticket['id_demande'], 'revision' => $ticket['revision'], 'message' => '']);
$ticket = mr_requests($db, MR_LIBRARY, 2)[0];
mr_check($ticket['statut'] === 'À retirer' && $db->query("SELECT situation FROM bibliotheque_document WHERE id_document = 1")->fetchColumn() === 'Réservé');
mr_handle($db, MR_LIBRARY, 2, [
    'action' => 'lend', 'demande' => $ticket['id_demande'], 'revision' => $ticket['revision'],
    'message' => '', 'echeance' => (new DateTimeImmutable('+7 days'))->format('Y-m-d'),
]);
$ticket = mr_requests($db, MR_LIBRARY, 2)[0];
mr_check($ticket['statut'] === 'En prêt' && $ticket['id_pret'] > 0);
mr_handle($db, MR_LIBRARY, 2, ['action' => 'return', 'demande' => $ticket['id_demande'], 'revision' => $ticket['revision'], 'message' => 'Document intact']);
$ticket = mr_requests($db, MR_LIBRARY, 2)[0];
mr_check($ticket['statut'] === 'Retour enregistré' && $ticket['date_retour'] !== null);
mr_check($db->query("SELECT situation FROM bibliotheque_document WHERE id_document = 1")->fetchColumn() === 'Disponible');
mr_check(count(mr_history($db, MR_LIBRARY, 2, [$ticket['id_demande']])[$ticket['id_demande']]) === 3);
mr_handle($db, MR_READER, 1, [
    'action' => 'create', 'categorie' => 'Portail institutionnel', 'sujet' => 'Connexion impossible',
    'priorite' => 'Élevée', 'description' => 'Impossible d’ouvrir le module stages',
]);
$it = mr_requests($db, MR_SUPPORT, 3)[0];
mr_check(mr_requests($db, MR_LIBRARY, 2)[0]['id_demande'] !== $it['id_demande']);
mr_denied(fn() => mr_handle($db, MR_LIBRARY, 2, ['action' => 'claim', 'demande' => $it['id_demande'], 'revision' => $it['revision'], 'message' => '']));
mr_handle($db, MR_SUPPORT, 3, ['action' => 'claim', 'demande' => $it['id_demande'], 'revision' => $it['revision'], 'message' => '']);
$it = mr_requests($db, MR_SUPPORT, 3)[0];
mr_denied(fn() => mr_handle($db, MR_SUPPORT, 9, [
    'action' => 'resolve', 'demande' => $it['id_demande'], 'revision' => $it['revision'], 'message' => 'Pas mon ticket',
]));
mr_handle($db, MR_SUPPORT, 3, [
    'action' => 'resolve', 'demande' => $it['id_demande'], 'revision' => $it['revision'], 'message' => 'Cache du navigateur vidé',
]);
$it = mr_requests($db, MR_READER, 1)[0];
mr_check($it['statut'] === 'Résolue');
mr_handle($db, MR_READER, 1, ['action' => 'reopen', 'demande' => $it['id_demande'], 'revision' => $it['revision'], 'message' => 'Le problème persiste']);
$it = mr_requests($db, MR_SUPPORT, 3)[0];
mr_check($it['statut'] === 'En traitement');
mr_handle($db, MR_SUPPORT, 3, [
    'action' => 'resolve', 'demande' => $it['id_demande'], 'revision' => $it['revision'], 'message' => 'Mot de session renouvelé',
]);
$it = mr_requests($db, MR_READER, 1)[0];
mr_handle($db, MR_READER, 1, ['action' => 'confirm', 'demande' => $it['id_demande'], 'revision' => $it['revision'], 'message' => '']);
mr_check(mr_requests($db, MR_READER, 1)[0]['statut'] === 'Clôturée');
mr_handle($db, MR_READER, 1, [
    'action' => 'create', 'categorie' => 'Suggestion d’acquisition', 'sujet' => 'Guide infirmier 2026',
    'priorite' => 'Faible', 'description' => 'Référence demandée par la promotion L2',
]);
$acq = mr_requests($db, MR_LIBRARY, 2)[0];
mr_check($acq['categorie'] === 'Suggestion d’acquisition');
mr_handle($db, MR_LIBRARY, 2, [
    'action' => 'answer', 'demande' => $acq['id_demande'], 'revision' => $acq['revision'],
    'message' => 'Proposition transmise au circuit d’acquisition',
]);
mr_check(mr_requests($db, MR_LIBRARY, 2)[0]['statut'] === 'Clôturée');
echo "mission_ressources_test: OK\n";
