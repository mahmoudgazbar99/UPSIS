<?php
declare(strict_types=1);

require_once __DIR__ . '/../../application/support/mission_logistique.php';

// Isolated service doubles; no application bootstrap, session or external database.
function is_service(): bool { return $GLOBALS['service']; }
function current_service_id(): int { return $GLOBALS['actor']; }
function current_service_slug(): string { return $GLOBALS['scope']; }
function check_ml(bool $ok): void
{
    if (!$ok) {
        throw new RuntimeException('Échec de vérification : ' . debug_backtrace()[0]['line']);
    }
}
function denied_ml(callable $operation): void
{
    try {
        $operation();
    } catch (DomainException $error) {
        return;
    }
    throw new RuntimeException('Opération acceptée à tort : ' . debug_backtrace()[0]['line']);
}

$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec("PRAGMA foreign_keys = ON;
    CREATE TABLE laboratoire_equipement (id_equipement INTEGER PRIMARY KEY, nom TEXT, lieu TEXT, situation TEXT);
    CREATE TABLE maintenance_intervention (id_intervention INTEGER PRIMARY KEY, lieu TEXT, domaine TEXT,
        demande TEXT, situation TEXT, rapport TEXT DEFAULT '', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP);
    CREATE TABLE magasin_article (id_article INTEGER PRIMARY KEY, nom TEXT, code TEXT, unite TEXT, quantite INTEGER);
    CREATE TABLE magasin_mouvement (id_mouvement INTEGER PRIMARY KEY, id_article INTEGER, nature TEXT, quantite INTEGER, beneficiaire TEXT);
    INSERT INTO laboratoire_equipement VALUES (1, 'Moniteur', 'Salle 1', 'Disponible');
    INSERT INTO magasin_article VALUES (1, 'Câble', 'C1', 'unité', 5)");
ml_ensure($db);
ml_ensure($db);
$service = false;
$actor = 1;
$scope = ML_LAB;
denied_ml(fn() => ml_rows($db));
$service = true;
$scope = 'autre-service';
denied_ml(fn() => ml_rows($db));
$scope = ML_LAB;
$report = ['action' => 'signaler', 'id_equipement' => 1, 'priorite' => 'Urgente', 'demande' => 'Écran éteint'];
ml_handle($db, $report);
denied_ml(fn() => ml_handle($db, $report));
check_ml(ml_rows($db)['equipment'] === []);
$plan = ['action' => 'planifier', 'id_intervention' => 1, 'date' => date('Y-m-d'),
    'intervenant' => 'Atelier', 'autorisation' => 'SG-001'];
denied_ml(fn() => ml_handle($db, $plan));
$actor = 2;
check_ml(ml_rows($db)['jobs'] === []);
$scope = ML_TECH;
$close = ['action' => 'clore', 'id_intervention' => 1, 'rapport' => 'Câble remplacé, écran fonctionnel'];
denied_ml(fn() => ml_handle($db, $close));
denied_ml(fn() => ml_handle($db, ['date' => '2030-02-30'] + $plan));
ml_handle($db, $plan);
$request = ['action' => 'demander', 'id_intervention' => 1, 'id_article' => 1, 'quantite' => 2, 'motif' => 'Remplacement'];
denied_ml(fn() => ml_handle($db, ['quantite' => -2] + $request));
ml_handle($db, $request);
denied_ml(fn() => ml_handle($db, $request));
denied_ml(fn() => ml_handle($db, $close));
$issue = ['action' => 'servir', 'id_piece' => 1, 'decision' => 'SG-002', 'receptionnaire' => 'Atelier', 'bon_signe' => 'BS-1'];
denied_ml(fn() => ml_handle($db, $issue));
check_ml(!isset(ml_rows($db)['parts'][1][0]['stock']));
$scope = ML_STORE;
$actor = 3;
check_ml(ml_rows($db)['jobs'] === [] && ml_rows($db)['parts'][1][0]['stock'] === 5);
denied_ml(fn() => ml_handle($db, ['bon_signe' => ''] + $issue));
ml_handle($db, $issue);
denied_ml(fn() => ml_handle($db, $issue));
$scope = ML_TECH;
$actor = 2;
ml_handle($db, ['quantite' => 4] + $request);
$scope = ML_STORE;
$actor = 3;
denied_ml(fn() => ml_handle($db, ['id_piece' => 2, 'bon_signe' => 'BS-2'] + $issue));
ml_handle($db, ['action' => 'indisponible', 'id_piece' => 2, 'decision' => 'Stock insuffisant']);
check_ml((int) $db->query('SELECT quantite FROM magasin_article')->fetchColumn() === 3);
check_ml((int) $db->query('SELECT COUNT(*) FROM magasin_mouvement')->fetchColumn() === 1);
$scope = ML_TECH;
$actor = 2;
denied_ml(fn() => ml_handle($db, ['rapport' => ''] + $close));
ml_handle($db, $close);
$scope = ML_LAB;
$inspect = ['action' => 'remettre', 'id_intervention' => 1, 'controle' => 'Affichage vérifié'];
denied_ml(fn() => ml_handle($db, $inspect));
$actor = 1;
check_ml(ml_rows($db)['equipment'] === []);
ml_handle($db, $inspect);
denied_ml(fn() => ml_handle($db, $inspect));
check_ml(count(ml_rows($db)['equipment']) === 1);
ml_handle($db, $report);
check_ml(count(ml_rows($db)['jobs']) === 2);
echo "OK : circuit logistique et cloisonnement\n";
