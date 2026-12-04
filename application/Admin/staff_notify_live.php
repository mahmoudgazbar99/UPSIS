<?php
declare(strict_types=1);

require_once app_path('bootstrap.php');
require_once app_path('support/student_portal.php');
require_admin();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$presenceCount = 0;
$presenceStamp = '0';
$presenceLatest = null;
$studentCount = 0;
$studentStamp = '0';
$eliminationCount = 0;

try {
    attestation_ensure_tables(db());
    $rows = db()->query(
        'SELECT d.id_demande, d.cin, d.motif, d.date_demande, e.nom, e.prenom
         FROM demande_attestation d
         JOIN etudiant e ON e.id_etudiant = d.id_etudiant
         WHERE d.statut = "en_attente"
         ORDER BY d.date_demande DESC, d.id_demande DESC
         LIMIT 8'
    )->fetchAll();
    $presenceCount = attestation_pending_count(db());
    if ($rows) {
        $newest = $rows[0];
        $presenceLatest = [
            'id' => (int) $newest['id_demande'],
            'title' => 'Demande d’attestation',
            'body' => trim((string) $newest['prenom'] . ' ' . (string) $newest['nom']),
            'link' => 'demandes_presence.php?embed=1',
        ];
        $presenceStamp = $presenceCount . ':' . (string) ((int) $newest['id_demande']);
    }
} catch (Throwable $error) {
    $presenceCount = 0;
    $presenceStamp = '0';
    $presenceLatest = null;
}

try {
    $pdo = db();
    $studentCount = student_portal_pending_count($pdo);
    $studentStamp = student_portal_pending_stamp($pdo);
} catch (Throwable $error) {
    $studentCount = 0;
    $studentStamp = '0';
}

try {
    $eliminationCount = (int) (presence_elimination_alerts(db())['counts']['total'] ?? 0);
} catch (Throwable $error) {
    $eliminationCount = 0;
}

$total = $presenceCount + $studentCount + $eliminationCount;
$stamp = $presenceStamp . '|' . $studentStamp . '|' . $eliminationCount;

echo json_encode([
    'total' => $total,
    'stamp' => $stamp,
    'presence' => [
        'count' => $presenceCount,
        'stamp' => $presenceStamp,
        'latest' => $presenceLatest,
    ],
    'students' => [
        'count' => $studentCount,
        'stamp' => $studentStamp,
        'latest' => $studentCount > 0 ? [
            'title' => 'Demandes étudiantes',
            'body' => $studentCount . ' demande' . ($studentCount > 1 ? 's' : '') . ' en attente',
            'link' => 'demandes_etudiants.php?embed=1',
        ] : null,
    ],
    'elimination' => [
        'count' => $eliminationCount,
        'latest' => $eliminationCount > 0 ? [
            'title' => 'Alertes d’élimination',
            'body' => $eliminationCount . ' alerte' . ($eliminationCount > 1 ? 's' : ''),
            'link' => 'alertes_elimination.php?embed=1',
        ] : null,
    ],
], JSON_UNESCAPED_UNICODE);
