<?php
declare(strict_types=1);

require_once __DIR__ . '/../../application/pgsql.php';
require_once __DIR__ . '/../../application/support/mission_demandes.php';

function expectDemande(bool $ok, string $case): void
{
    if (!$ok) {
        throw new RuntimeException($case);
    }
}

function deniedDemande(callable $attempt): void
{
    try {
        $attempt();
    } catch (DomainException) {
        return;
    }
    throw new RuntimeException('Opération acceptée à tort');
}

$catalogue = [
    'ressources-humaines' => ['title' => 'Ressources humaines', 'welcome' => ''],
    'comptabilite' => ['title' => 'Comptabilité', 'welcome' => ''],
    'personnel' => ['title' => 'Personnel administratif et technique', 'welcome' => ''],
    'direction-gouvernance-et-pilotage' => ['title' => 'Direction, gouvernance et pilotage institutionnel', 'welcome' => ''],
    'service-technique-et-maintenance' => ['title' => 'Service technique et maintenance', 'welcome' => ''],
    'espace-diplome' => ['title' => 'Espace personnel des diplômés', 'welcome' => ''],
    'partenaires-de-stage' => ['title' => 'Partenaires et établissements de stage', 'welcome' => ''],
    'conseils-et-commissions' => ['title' => 'Membre des conseils et commissions', 'welcome' => ''],
];

$db = new AppPdo('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec('PRAGMA foreign_keys = ON');
$db->exec('CREATE TABLE service_user (
    id_service INTEGER PRIMARY KEY,
    service_slug TEXT NOT NULL,
    username TEXT NOT NULL,
    nom TEXT NOT NULL,
    password TEXT NOT NULL,
    active INTEGER NOT NULL DEFAULT 1
)');
$insert = $db->prepare('INSERT INTO service_user (id_service, service_slug, username, nom, password, active) VALUES (?,?,?,?,?,?)');
foreach ([
    [1, 'ressources-humaines', 'rh', 'Bureau RH', 'x', 1],
    [2, 'comptabilite', 'cpt', 'Bureau Comptabilité', 'x', 1],
    [3, 'personnel', 'pers', 'Agent personnel', 'x', 1],
    [4, 'direction-gouvernance-et-pilotage', 'dir', 'Direction', 'x', 1],
    [5, 'service-technique-et-maintenance', 'tec', 'Maintenance', 'x', 1],
    [6, 'espace-diplome', 'dip', 'Diplômé', 'x', 1],
    [7, 'comptabilite', 'cpt2', 'Second comptable', 'x', 1],
] as $row) {
    $insert->execute($row);
}

$internes = MissionDemandes::internes($catalogue);
expectDemande(!isset($internes['espace-diplome'], $internes['partenaires-de-stage'], $internes['conseils-et-commissions']), 'Exclusions globales');
expectDemande(isset($internes['personnel'], $internes['ressources-humaines']), 'Demandeurs internes');

deniedDemande(static fn () => new MissionDemandes($db, 'espace-diplome', 6, $catalogue));
deniedDemande(static fn () => new MissionDemandes($db, 'ressources-humaines', 0, $catalogue));

$rh = new MissionDemandes($db, 'ressources-humaines', 1, $catalogue);
$cpt = new MissionDemandes($db, 'comptabilite', 2, $catalogue);
$pers = new MissionDemandes($db, 'personnel', 3, $catalogue);
$dir = new MissionDemandes($db, 'direction-gouvernance-et-pilotage', 4, $catalogue);
$tec = new MissionDemandes($db, 'service-technique-et-maintenance', 5, $catalogue);
$rh->installer();

expectDemande($rh->categorie() === 'DEM-PER' && $tec->categorie() === 'DEM-TEC' && $dir->categorie() === 'DEM-DIR', 'Catégories CDC');
expectDemande(!isset($pers->destinations['personnel']) && !array_filter($rh->annuaire(), fn($r) => $r['service_slug'] === 'personnel'), 'Personnel exclu des destinataires');

deniedDemande(static fn () => $pers->enregistrer([
    'action' => 'creer', 'cible' => 'personnel', 'objet' => 'Auto', 'description' => 'Interdit', 'priorite' => 'Normale', 'etat' => 'sent',
]));

$brouillon = $pers->enregistrer([
    'action' => 'creer', 'cible' => 'ressources-humaines', 'objet' => 'Attestation', 'description' => 'Pour dossier', 'priorite' => 'Normale', 'etat' => 'draft',
]);
expectDemande($cpt->demandes() === [] && count($pers->demandes()) === 1 && $rh->demandes() === [], 'Brouillon privé');
$pers->enregistrer(['action' => 'traiter', 'ref' => $brouillon, 'revision' => '1', 'etat' => 'sent']);
expectDemande(count($rh->demandes()) === 1, 'Soumission visible destinataire');

$row = $rh->demande($brouillon);
expectDemande($row['etat'] === 'sent' && $rh->transitions($row) === ['received'], 'Réception attendue');
deniedDemande(static fn () => $cpt->enregistrer(['action' => 'traiter', 'ref' => $brouillon, 'revision' => '2', 'etat' => 'received']));
$rh->enregistrer(['action' => 'traiter', 'ref' => $brouillon, 'revision' => '2', 'etat' => 'received']);
$rh->enregistrer(['action' => 'traiter', 'ref' => $brouillon, 'revision' => '3', 'etat' => 'working']);
deniedDemande(static fn () => $rh->enregistrer([
    'action' => 'traiter', 'ref' => $brouillon, 'revision' => '4', 'etat' => 'accepted', 'decision' => '', 'reponse' => 'ok',
]));
deniedDemande(static fn () => $rh->enregistrer([
    'action' => 'traiter', 'ref' => $brouillon, 'revision' => '4', 'etat' => 'accepted', 'decision' => 'EXT-1', 'reponse' => '',
]));
$rh->enregistrer([
    'action' => 'traiter', 'ref' => $brouillon, 'revision' => '4', 'etat' => 'accepted', 'decision' => 'EXT-1', 'reponse' => 'Validé hors portail',
]);
$detail = $pers->demande($brouillon);
expectDemande(
    $detail['etat'] === 'accepted'
    && count($detail['historique']) === 5
    && str_contains($detail['historique'][4]['reponse'], 'EXT-1'),
    'Historique sans approbation automatique'
);
$rh->enregistrer(['action' => 'traiter', 'ref' => $brouillon, 'revision' => '5', 'etat' => 'closed', 'reponse' => 'Classé']);

$transmise = $tec->enregistrer([
    'action' => 'creer', 'cible' => 'ressources-humaines', 'objet' => 'Intervention', 'description' => 'Fuite', 'priorite' => 'Haute', 'etat' => 'sent',
]);
$rh->enregistrer(['action' => 'traiter', 'ref' => $transmise, 'revision' => '1', 'etat' => 'received']);
deniedDemande(static fn () => $rh->enregistrer([
    'action' => 'traiter', 'ref' => $transmise, 'revision' => '2', 'etat' => 'forwarded', 'cible' => 'personnel', 'reponse' => 'Non',
]));
$rh->enregistrer([
    'action' => 'traiter', 'ref' => $transmise, 'revision' => '2', 'etat' => 'forwarded', 'cible' => 'comptabilite', 'reponse' => 'Budget nécessaire',
]);
expectDemande($cpt->demande($transmise)['etat'] === 'forwarded' && $rh->transitions($cpt->demande($transmise)) === [], 'Transmission sans délégation');
$cpt->enregistrer(['action' => 'traiter', 'ref' => $transmise, 'revision' => '3', 'etat' => 'received']);

$notif = $dir->enregistrer([
    'action' => 'diffuser',
    'nature' => 'Institutionnelle',
    'objet' => 'Conseil',
    'contenu' => 'Réunion reportée',
    'destinataires' => ['s:comptabilite', 'i:2'],
    'publication' => '',
]);
$boite = $cpt->notifications(false);
expectDemande(count($boite) === 1 && $boite[0]['ref'] === $notif, 'Diffusion individuelle dédupliquée');
$second = new MissionDemandes($db, 'comptabilite', 7, $catalogue);
expectDemande(count($second->notifications(false)) === 1, 'Diffusion au service entier');
deniedDemande(static fn () => $rh->enregistrer(['action' => 'lire', 'ref' => $notif]));
$cpt->enregistrer(['action' => 'lire', 'ref' => $notif]);
$cpt->enregistrer(['action' => 'archiver', 'ref' => $notif]);
expectDemande($cpt->notifications(false)[0]['archivage'] !== null && count($dir->notifications(true)) === 2, 'Lecture, archivage et historique');

deniedDemande(static fn () => $dir->enregistrer([
    'action' => 'diffuser', 'nature' => 'Institutionnelle', 'objet' => 'X', 'contenu' => 'Y', 'destinataires' => ['s:personnel'], 'publication' => '',
]));
deniedDemande(static fn () => $dir->enregistrer([
    'action' => 'diffuser', 'nature' => 'Institutionnelle', 'objet' => 'X', 'contenu' => 'Y', 'destinataires' => ['i:3'], 'publication' => '',
]));

echo "mission_demande_test: OK\n";
