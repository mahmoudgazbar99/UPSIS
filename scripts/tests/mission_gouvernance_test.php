<?php
declare(strict_types=1);

require_once __DIR__ . '/../../application/pgsql.php';
require_once __DIR__ . '/../../application/support/mission_gouvernance.php';

function gov_ok(bool $value, string $case): void
{
    if (!$value) {
        throw new RuntimeException($case);
    }
}

function gov_deny(callable $attempt): void
{
    try {
        $attempt();
    } catch (DomainException) {
        return;
    }
    throw new RuntimeException('Opération acceptée à tort');
}

$db = new AppPdo('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
gov_ensure($db);
gov_ensure($db);

$quality = GOV_QUA;
$direction = GOV_DIR;
$councils = GOV_CON;
$actorQ = 11;
$actorD = 12;
$actorC = 13;

gov_deny(static fn () => gov_save($db, 'admin', 1, ['operation' => 'reunion', 'reference' => 'R1']));
gov_deny(static fn () => gov_save($db, $quality, 0, ['operation' => 'reunion', 'reference' => 'R1']));
gov_deny(static fn () => gov_save($db, $direction, $actorD, [
    'operation' => 'indicateur',
    'reference' => 'IND-DIR',
    'titre' => 'Taux',
    'domaine' => 'Pédagogie',
    'objectif' => 'Réussite',
    'definition' => 'Définition',
    'formule' => 'A/B',
    'unite' => '%',
    'source' => 'MOD-EXA',
    'responsable' => 'Cellule',
    'frequence' => 'Semestrielle',
    'cible' => '80',
]));

$indicator = [
    'operation' => 'indicateur',
    'reference' => 'ind-01',
    'titre' => 'Taux de validation',
    'domaine' => 'Examens',
    'objectif' => 'Réussite institutionnelle',
    'definition' => 'Part des validations sur les inscrits',
    'formule' => 'validations / inscrits * 100',
    'unite' => '%',
    'source' => 'MOD-EXA',
    'responsable' => 'Cellule qualité',
    'frequence' => 'Semestrielle',
    'cible' => '75',
];
gov_save($db, $quality, $actorQ, $indicator);
gov_deny(static fn () => gov_save($db, $quality, $actorQ, $indicator));

$rows = gov_rows($db, $quality);
gov_ok(($rows['IND-01']['statut'] ?? '') === 'À renseigner', 'Création indicateur');
gov_save($db, $quality, $actorQ, [
    'operation' => 'mesure',
    'reference' => 'IND-01',
    'revision' => '1',
    'periode' => '2026-S1',
    'valeur' => '72,5',
    'analyse' => 'Mesure provisoire',
]);
gov_ok(gov_rows($db, $quality)['IND-01']['statut'] === 'Provisoire', 'Mesure provisoire');
gov_ok(gov_rows($db, $direction, true) === [], 'Pas encore publié pour la Direction');
gov_save($db, $quality, $actorQ, ['operation' => 'controler', 'reference' => 'IND-01', 'revision' => '2']);
gov_save($db, $quality, $actorQ, ['operation' => 'valider', 'reference' => 'IND-01', 'revision' => '3']);
gov_save($db, $quality, $actorQ, ['operation' => 'publier', 'reference' => 'IND-01', 'revision' => '4']);
$published = gov_rows($db, $direction, true);
gov_ok(isset($published['IND-01']) && $published['IND-01']['statut'] === 'Publié', 'Publication Direction');
gov_deny(static fn () => gov_save($db, $direction, $actorD, [
    'operation' => 'mesure',
    'reference' => 'IND-01',
    'revision' => '5',
    'periode' => '2026-S2',
    'valeur' => '80',
    'analyse' => 'Interdit',
]));

$meeting = [
    'operation' => 'reunion',
    'reference' => 'CS-2026-01',
    'titre' => 'Conseil scientifique',
    'instance' => 'Conseil scientifique',
    'date' => '2020-01-01T10:00',
    'lieu' => 'Salle du conseil',
    'president' => 'Directeur',
    'secretaire' => 'Secrétaire',
    'ordre' => '1. Bilan\n2. Décisions',
    'documents' => 'DIR-DOC-09',
    'modalites' => 'Présentiel',
    'quorum' => '2',
];
gov_save($db, $councils, $actorC, $meeting);
$rev = (int) gov_rows($db, $councils)['CS-2026-01']['revision'];
gov_deny(static fn () => gov_save($db, $councils, $actorC, [
    'operation' => 'confirmer',
    'reference' => 'CS-2026-01',
    'revision' => (string) $rev,
]));
gov_save($db, $councils, $actorC, [
    'operation' => 'membre',
    'reference' => 'CS-2026-01',
    'revision' => (string) $rev,
    'nom' => 'Amira Ben Ali',
    'fonction' => 'Membre',
    'email' => 'amira@upsis.tn',
]);
$rev++;
gov_save($db, $councils, $actorC, [
    'operation' => 'membre',
    'reference' => 'CS-2026-01',
    'revision' => (string) $rev,
    'nom' => 'Sami Trabelsi',
    'fonction' => 'Membre',
    'email' => 'sami@upsis.tn',
]);
$rev++;
gov_deny(static fn () => gov_save($db, $councils, $actorC, [
    'operation' => 'membre',
    'reference' => 'CS-2026-01',
    'revision' => (string) $rev,
    'nom' => 'Doublon',
    'fonction' => 'Invité',
    'email' => 'amira@upsis.tn',
]));
gov_save($db, $councils, $actorC, [
    'operation' => 'confirmer',
    'reference' => 'CS-2026-01',
    'revision' => (string) $rev,
]);
$rev++;
$members = array_keys(gov_rows($db, $councils)['CS-2026-01']['data']['membres']);
gov_ok(count($members) === 2, 'Deux membres');
$letter = gov_invitation(gov_rows($db, $councils)['CS-2026-01'], $members[0]);
gov_ok(str_contains($letter, 'Amira Ben Ali') && str_contains($letter, 'Conseil scientifique'), 'Convocation individuelle');
foreach ($members as $id) {
    gov_save($db, $councils, $actorC, [
        'operation' => 'envoi',
        'reference' => 'CS-2026-01',
        'revision' => (string) $rev,
        'membre' => $id,
        'canal' => 'Remise en main propre contre émargement',
    ]);
    $rev++;
}
gov_ok(gov_rows($db, $councils)['CS-2026-01']['statut'] === 'Convoquée', 'Réunion convoquée');
$presence = [];
foreach ($members as $id) {
    $presence[$id] = 'Présent';
}
gov_save($db, $councils, $actorC, [
    'operation' => 'tenir',
    'reference' => 'CS-2026-01',
    'revision' => (string) $rev,
    'presence' => $presence,
]);
$rev++;
gov_ok(gov_rows($db, $councils)['CS-2026-01']['statut'] === 'Tenue', 'Séance tenue');
gov_save($db, $councils, $actorC, [
    'operation' => 'pv',
    'reference' => 'CS-2026-01',
    'revision' => (string) $rev,
    'texte' => "Avis consultatif distinct.\nDécision : poursuivre le plan d'action qualité.",
]);
$rev++;
gov_save($db, $councils, $actorC, ['operation' => 'soumettre', 'reference' => 'CS-2026-01', 'revision' => (string) $rev]);
$rev++;
gov_save($db, $councils, $actorC, ['operation' => 'valider', 'reference' => 'CS-2026-01', 'revision' => (string) $rev]);
$rev++;
gov_ok(gov_rows($db, $councils)['CS-2026-01']['statut'] === 'PV validé', 'PV validé');

gov_save($db, $councils, $actorC, [
    'operation' => 'action',
    'reference' => 'ACT-01',
    'titre' => 'Mettre à jour le plan qualité',
    'constat' => 'Recommandation du conseil',
    'responsable' => 'Cellule qualité',
    'echeance' => '2099-12-31',
    'resultat' => 'Plan actualisé',
    'origine' => 'CS-2026-01',
]);
gov_save($db, $councils, $actorC, ['operation' => 'demarrer', 'reference' => 'ACT-01', 'revision' => '1']);
gov_save($db, $councils, $actorC, [
    'operation' => 'realiser',
    'reference' => 'ACT-01',
    'revision' => '2',
    'preuve' => 'Plan qualité v2 déposé',
]);
gov_deny(static fn () => gov_save($db, $councils, $actorC, [
    'operation' => 'cloturer',
    'reference' => 'ACT-01',
    'revision' => '3',
]));
gov_save($db, $councils, $actorC, [
    'operation' => 'reprendre',
    'reference' => 'ACT-01',
    'revision' => '3',
    'controle' => 'Efficacité non démontrée',
]);
gov_ok(gov_rows($db, $councils)['ACT-01']['statut'] === 'Efficacité non confirmée', 'Réalisation ≠ efficacité');
gov_save($db, $councils, $actorC, ['operation' => 'demarrer', 'reference' => 'ACT-01', 'revision' => '4']);
gov_save($db, $councils, $actorC, [
    'operation' => 'realiser',
    'reference' => 'ACT-01',
    'revision' => '5',
    'preuve' => 'Preuve complémentaire',
]);
gov_save($db, $councils, $actorC, [
    'operation' => 'confirmer',
    'reference' => 'ACT-01',
    'revision' => '6',
    'controle' => 'Efficacité confirmée sur indicateurs',
]);
gov_save($db, $councils, $actorC, ['operation' => 'cloturer', 'reference' => 'ACT-01', 'revision' => '7']);
gov_ok(gov_rows($db, $councils)['ACT-01']['statut'] === 'Clôturée', 'Action clôturée');
gov_ok(gov_rows($db, $quality) !== gov_rows($db, $councils), 'Isolation des bureaux');
gov_deny(static fn () => gov_save($db, $councils, $actorC, [
    'operation' => 'cloturer',
    'reference' => 'ACT-01',
    'revision' => '7',
]));

fwrite(STDOUT, "mission_gouvernance_test: OK\n");
