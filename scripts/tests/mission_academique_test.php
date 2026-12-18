<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$failures = [];
$expect = static function (bool $ok, string $message) use (&$failures): void {
    if (!$ok) {
        $failures[] = $message;
    }
};

$GLOBALS['mission_test_auth'] = [
    'service' => true,
    'slug' => 'partenaires-de-stage',
    'service_id' => 7,
    'stage' => false,
    'stage_id' => 0,
    'admin' => false,
    'review' => false,
];

function is_service(): bool
{
    return (bool) $GLOBALS['mission_test_auth']['service'];
}
function is_stage(): bool
{
    return (bool) $GLOBALS['mission_test_auth']['stage'];
}
function is_admin(): bool
{
    return (bool) $GLOBALS['mission_test_auth']['admin'];
}
function current_service_slug(): string
{
    return (string) $GLOBALS['mission_test_auth']['slug'];
}
function current_service_id(): int
{
    return (int) $GLOBALS['mission_test_auth']['service_id'];
}
function current_stage_id(): int
{
    return (int) $GLOBALS['mission_test_auth']['stage_id'];
}
function role_can(string $permission): bool
{
    return (bool) $GLOBALS['mission_test_auth']['review'] && $permission === 'stage.review';
}

require $root . '/application/support/mission_academique.php';
require $root . '/application/support/mission_academique_examens.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

mission_capacity_schema($pdo);
$pdo->exec("CREATE TABLE service_user (
    id_service INTEGER PRIMARY KEY, service_slug TEXT NOT NULL, nom TEXT NOT NULL DEFAULT ''
)");
$pdo->exec("INSERT INTO service_user (id_service, service_slug, nom) VALUES (7, 'partenaires-de-stage', 'Hôpital régional')");
$payload = [
    'unite' => 'Urgences',
    'specialite' => 'Soins infirmiers',
    'niveau' => 'L2',
    'type_stage' => 'Stage obligatoire',
    'debut' => '2026-03-01',
    'fin' => '2026-03-31',
    'places' => '4',
];
mission_propose($pdo, $payload);
$mine = mission_capacities($pdo);
$expect(count($mine) === 1 && $mine[0]['statut'] === 'En attente', 'A partner only sees the own pending capacity.');
try {
    mission_propose($pdo, $payload);
    $expect(false, 'Duplicate capacity for the same period must be refused.');
} catch (InvalidArgumentException) {
    $expect(true, 'Duplicate capacity for the same period must be refused.');
}

$GLOBALS['mission_test_auth']['service'] = false;
$GLOBALS['mission_test_auth']['slug'] = '';
$GLOBALS['mission_test_auth']['service_id'] = 0;
try {
    mission_capacities($pdo);
    $expect(false, 'A foreign account cannot list partner capacities.');
} catch (DomainException) {
    $expect(true, 'A foreign account cannot list partner capacities.');
}

$GLOBALS['mission_test_auth']['stage'] = true;
$GLOBALS['mission_test_auth']['stage_id'] = 3;
$GLOBALS['mission_test_auth']['review'] = true;
$queue = mission_capacities($pdo);
$expect(count($queue) === 1, 'Stage staff can review every pending capacity.');
mission_review($pdo, [
    'decision' => 'confirmer',
    'reference' => $queue[0]['reference'],
    'confirmees' => '3',
    'reponse' => 'Trois places confirmées.',
]);
$confirmed = mission_capacities($pdo);
$expect(
    $confirmed[0]['statut'] === 'Confirmée' && (int) $confirmed[0]['confirmees'] === 3,
    'A confirmation stores the accepted number of places.'
);
try {
    mission_review($pdo, [
        'decision' => 'refuser',
        'reference' => $queue[0]['reference'],
        'reponse' => 'Déjà traitée.',
    ]);
    $expect(false, 'A settled capacity cannot be reviewed twice.');
} catch (InvalidArgumentException) {
    $expect(true, 'A settled capacity cannot be reviewed twice.');
}

$GLOBALS['mission_test_auth'] = [
    'service' => true,
    'slug' => 'direction-pedagogique',
    'service_id' => 11,
    'stage' => false,
    'stage_id' => 0,
    'admin' => false,
    'review' => false,
];
$pdo->exec('CREATE TABLE groupe (id_groupe INTEGER PRIMARY KEY, semestre TEXT)');
$pdo->exec('CREATE TABLE enseignant (id_enseignant INTEGER PRIMARY KEY)');
$pdo->exec('CREATE TABLE emploi_temps (
    id_emploi INTEGER PRIMARY KEY, id_groupe INTEGER, id_mat INTEGER, id_enseignant INTEGER, semaine INTEGER
)');
$pdo->exec("INSERT INTO groupe VALUES (1, 'S1'), (2, 'S1')");
$pdo->exec('INSERT INTO enseignant VALUES (1)');
$pdo->exec('INSERT INTO emploi_temps (id_groupe, id_mat, id_enseignant, semaine) VALUES
    (1, 10, 1, 1), (1, 11, NULL, 1), (2, 10, 1, 1)');
$teaching = mission_teaching($pdo);
$expect(
    (int) $teaching[0]['seances'] === 3
    && (int) $teaching[0]['matieres'] === 2
    && (int) $teaching[0]['groupes'] === 2
    && (int) $teaching[0]['enseignants'] === 1
    && (int) $teaching[0]['sans_enseignant'] === 1,
    'Teaching indicators aggregate slots without student rows.'
);
$actions = mission_followups($pdo, [
    'action' => 'planifier',
    'public_cible' => 'Groupe A',
    'mesure' => 'Séance de soutien ECUE soins',
    'echeance' => '2026-04-15',
]);
$expect(count($actions) === 1 && $actions[0]['cloture'] === null, 'Direction pédagogique can plan a remediation action.');
$closed = mission_followups($pdo, [
    'action' => 'clore',
    'reference' => $actions[0]['reference'],
    'bilan' => 'Participation régulière.',
]);
$expect($closed[0]['bilan'] === 'Participation régulière.', 'Only the owning service can close its follow-up.');

$pdo->exec('CREATE TABLE examen_session (
    id_session INTEGER PRIMARY KEY AUTOINCREMENT,
    matiere TEXT NOT NULL,
    salle TEXT NOT NULL,
    debut TEXT NOT NULL,
    fin TEXT NOT NULL,
    statut TEXT NOT NULL
)');
mission_exam_schema($pdo);
mission_exam_save($pdo, [
    'matiere' => 'Anatomie',
    'salle' => 'Amphi 1',
    'debut' => '2026-06-01T08:00',
    'fin' => '2026-06-01T10:00',
    'formation' => 'Licence sciences infirmières',
    'niveau' => 'L1',
    'groupe' => 'G1',
    'session_label' => 'Principale',
    'surveillant' => 'Mme Ben Ali',
    'capacite' => '40',
    'convoques' => '38',
]);
try {
    mission_exam_save($pdo, [
        'matiere' => 'Physiologie',
        'salle' => 'amphi 1',
        'debut' => '2026-06-01T09:00',
        'fin' => '2026-06-01T11:00',
        'formation' => 'Licence sciences infirmières',
        'niveau' => 'L1',
        'groupe' => 'G2',
        'session_label' => 'Principale',
        'surveillant' => 'M. Karoui',
        'capacite' => '40',
        'convoques' => '20',
    ]);
    $expect(false, 'Room conflicts must block exam planning.');
} catch (InvalidArgumentException $exception) {
    $expect(str_contains($exception->getMessage(), 'salle'), 'Room conflicts must block exam planning.');
}
try {
    mission_exam_save($pdo, [
        'matiere' => 'Physiologie',
        'salle' => 'Amphi 2',
        'debut' => '2026-06-01T08:30',
        'fin' => '2026-06-01T09:30',
        'formation' => 'Licence sciences infirmières',
        'niveau' => 'L1',
        'groupe' => 'G1',
        'session_label' => 'Principale',
        'surveillant' => 'M. Karoui',
        'capacite' => '30',
        'convoques' => '25',
    ]);
    $expect(false, 'Group conflicts must block exam planning.');
} catch (InvalidArgumentException $exception) {
    $expect(str_contains($exception->getMessage(), 'groupe'), 'Group conflicts must block exam planning.');
}
try {
    mission_exam_save($pdo, [
        'matiere' => 'Physiologie',
        'salle' => 'Amphi 2',
        'debut' => '2026-06-01T08:30',
        'fin' => '2026-06-01T09:30',
        'formation' => 'Licence sciences infirmières',
        'niveau' => 'L1',
        'groupe' => 'G2',
        'session_label' => 'Principale',
        'surveillant' => 'Mme Ben Ali',
        'capacite' => '30',
        'convoques' => '25',
    ]);
    $expect(false, 'Supervisor conflicts must block exam planning.');
} catch (InvalidArgumentException $exception) {
    $expect(str_contains($exception->getMessage(), 'surveillant'), 'Supervisor conflicts must block exam planning.');
}
try {
    mission_exam_save($pdo, [
        'matiere' => 'Physiologie',
        'salle' => 'Amphi 2',
        'debut' => '2026-06-02T08:00',
        'fin' => '2026-06-02T10:00',
        'formation' => 'Licence sciences infirmières',
        'niveau' => 'L1',
        'groupe' => 'G2',
        'session_label' => 'Principale',
        'surveillant' => 'M. Karoui',
        'capacite' => '20',
        'convoques' => '25',
    ]);
    $expect(false, 'Capacity overflow must block exam planning.');
} catch (InvalidArgumentException $exception) {
    $expect(str_contains($exception->getMessage(), 'capacité'), 'Capacity overflow must block exam planning.');
}
mission_exam_save($pdo, [
    'matiere' => 'Physiologie',
    'salle' => 'Amphi 2',
    'debut' => '2026-06-02T08:00',
    'fin' => '2026-06-02T10:00',
    'formation' => 'Licence sciences infirmières',
    'niveau' => 'L1',
    'groupe' => 'G2',
    'session_label' => 'Principale',
    'surveillant' => 'M. Karoui',
    'capacite' => '30',
    'convoques' => '25',
]);
$count = (int) $pdo->query('SELECT COUNT(*) FROM examen_planification')->fetchColumn();
$expect($count === 2, 'Compatible exams remain accepted.');
$expect(mission_exam_key(' Amphi  1 ') === 'amphi 1', 'Exam labels are normalized before conflict checks.');

if ($failures !== []) {
    fwrite(STDERR, "mission_academique_test failed:\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}
fwrite(STDOUT, "mission_academique_test OK\n");
