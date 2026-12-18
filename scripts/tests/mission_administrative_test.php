<?php
declare(strict_types=1);

require_once __DIR__ . '/../../application/pgsql.php';
require_once __DIR__ . '/../../application/support/mission_administrative.php';

function expectMission(bool $value, string $case): void
{
    if (!$value) {
        throw new RuntimeException($case);
    }
}

function deniedMission(callable $attempt): void
{
    try {
        $attempt();
    } catch (DomainException $expected) {
        return;
    }
    throw new RuntimeException('Opération acceptée à tort');
}

function stepMission(MissionAdministrative $bureau, string $ref, int $revision, string $action, array $fields = []): void
{
    $bureau->handle($fields + [
        'ref' => $ref,
        'revision' => (string) $revision,
        'action' => $action,
        'observation' => 'Pièce test',
    ]);
}

// Exercise AppPdo SQL translation with synthetic data only, without loading app config.
$db = new AppPdo('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec('PRAGMA foreign_keys = ON');
$person = new MissionAdministrative($db, 'personnel', 1);
$other = new MissionAdministrative($db, 'personnel', 2);
$hr = new MissionAdministrative($db, 'ressources-humaines', 3);
$sg = new MissionAdministrative($db, 'secretariat-general', 4);
$finance = new MissionAdministrative($db, 'administration-et-finances', 5);
$accounting = new MissionAdministrative($db, 'comptabilite', 6);
$finance->ensure();
$person->ensure();
deniedMission(static fn () => new MissionAdministrative($db, 'admin', 7));
deniedMission(static fn () => new MissionAdministrative($db, 'personnel', 0));

$leave = [
    'action' => 'conge',
    'objet' => 'Congé annuel',
    'debut' => '2027-01-02',
    'fin' => '2027-01-04',
    'auteur' => '2',
];
deniedMission(static fn () => $hr->handle($leave));
deniedMission(static fn () => $person->handle(['fin' => '2027-02-29'] + $leave));
deniedMission(static fn () => $person->handle(['fin' => '2027-01-01'] + $leave));
$id = $person->handle($leave);
expectMission(!$other->dossiers() && !$sg->dossiers() && !$finance->dossiers(), 'Confidentialité du dépôt');
stepMission($hr, $id, 1, 'demander_piece');
deniedMission(static fn () => stepMission($other, $id, 2, 'completer'));
stepMission($person, $id, 2, 'completer');
deniedMission(static fn () => stepMission($hr, $id, 1, 'examiner'));
stepMission($hr, $id, 3, 'examiner');
stepMission($sg, $id, 4, 'orienter');
$row = $person->dossiers()[0];
expectMission($row['etat'] === 'attente' && count($row['history']) === 5 && !$sg->actions($row), 'Suivi sans approbation');
deniedMission(static fn () => stepMission($sg, $id, 5, 'approuver'));

$decision = [
    'autorite' => 'Externe',
    'decision' => 'TEST',
    'date_decision' => date('Y-m-d'),
];
$line = [
    'action' => 'budget',
    'exercice' => date('Y'),
    'poste' => 'Formation',
    'montant' => '100,001',
] + $decision;
deniedMission(static fn () => $sg->handle($line));
deniedMission(static fn () => $finance->handle(['montant' => '0.0001'] + $line));
$budget = $finance->handle($line);
deniedMission(static fn () => $finance->handle($line));
expectMission(!isset($hr->budgets()[0]['credit']) && !$accounting->budgets() && !$person->budgets(), 'Périmètre budgétaire');
$request = [
    'action' => 'depense',
    'objet' => 'Cours',
    'details' => 'Formation',
    'piece' => 'Devis',
    'budget' => $budget,
    'urgence' => 'Normale',
    'montant' => '60.001',
];
deniedMission(static fn () => $finance->handle($request));
deniedMission(static fn () => $hr->handle(['budget' => 'inconnu'] + $request));
$a = $hr->handle($request);
$b = $hr->handle($request);
$c = $hr->handle(['montant' => '40'] + $request);
foreach ([$a, $b, $c] as $ref) {
    deniedMission(static fn () => stepMission($hr, $ref, 1, 'verifier'));
    deniedMission(static fn () => stepMission($sg, $ref, 1, 'instruire'));
    stepMission($finance, $ref, 1, 'verifier');
    stepMission($sg, $ref, 2, 'instruire');
}
$proof = [
    'engagement' => 'ENG-1',
    'autorite' => 'Externe',
    'decision' => 'D1',
    'date_engagement' => date('Y-m-d'),
    'montant' => '60,001',
];
deniedMission(static fn () => stepMission($sg, $a, 3, 'engager', $proof));
deniedMission(static fn () => stepMission($finance, $a, 3, 'engager', ['montant' => '61'] + $proof));
deniedMission(static fn () => stepMission($finance, $a, 3, 'engager', ['date_engagement' => '2099-01-01'] + $proof));
stepMission($finance, $a, 3, 'engager', $proof);
stepMission($finance, $b, 3, 'engager', ['engagement' => 'ENG-2', 'montant' => '60.001'] + $proof);
$byRef = static function (array $rows, string $ref): array {
    foreach ($rows as $row) {
        if ($row['ref'] === $ref) {
            return $row;
        }
    }
    throw new RuntimeException('Dossier introuvable: ' . $ref);
};
expectMission($byRef($finance->dossiers(), $b)['etat'] === 'insuffisant', 'Crédit insuffisant');
stepMission($finance, $c, 3, 'engager', ['engagement' => 'ENG-3', 'montant' => '40'] + $proof);
$line = $finance->budgets()[0];
expectMission(
    (int) $line['engage'] === 100001 && MissionAdministrative::money((int) $line['credit'] - (int) $line['engage']) === '0,000 DT',
    'Solde budgétaire'
);
deniedMission(static fn () => stepMission($accounting, $a, 4, 'recevoir'));
stepMission($finance, $a, 4, 'transmettre');
deniedMission(static fn () => stepMission($finance, $a, 5, 'recevoir'));
stepMission($accounting, $a, 5, 'signaler');
stepMission($finance, $a, 6, 'transmettre');
stepMission($accounting, $a, 7, 'recevoir');
$handed = $accounting->dossiers()[0];
$hrSpend = $byRef($hr->dossiers(), $a);
expectMission(
    $handed['etat'] === 'recu'
    && count($handed['history']) === 4
    && !$hr->actions($handed)
    && !$sg->actions($handed)
    && count($person->dossiers()) === 1
    && $person->dossiers()[0]['budget'] === null
    && !isset($hrSpend['engagement']),
    'Remise comptable'
);

fwrite(STDOUT, "mission_administrative_test: OK\n");
