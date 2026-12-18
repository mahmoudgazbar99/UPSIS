<?php
declare(strict_types=1);

require_once __DIR__ . '/../../application/pgsql.php';
require_once __DIR__ . '/../../application/support/mission_diplome.php';

// Exercise the application's PostgreSQL SQL rewriter without connecting to a server.
$pdo = new AppPdo('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
mission_diplome_ensure($pdo);
mission_diplome_ensure($pdo);
$check = static function (bool $ok, string $case): void {
    if (!$ok) {
        throw new RuntimeException($case);
    }
};
$reject = static function (callable $operation): void {
    try {
        $operation();
    } catch (InvalidArgumentException $e) {
        return;
    }
    throw new RuntimeException('Opération acceptée à tort');
};
$personal = DIPLOME_PERSONNEL;
$staff = DIPLOME_BUREAU;

mission_diplome_save($pdo, $personal, 11, [
    'action' => 'profil', 'nom' => 'Amina Ben Salah', 'promotion' => '2022',
    'email' => 'amina@example.com', 'visible' => '1',
]);
mission_diplome_save($pdo, $personal, 12, [
    'action' => 'profil', 'nom' => 'Karim Trabelsi', 'promotion' => '2021',
    'email' => 'karim@example.com',
]);
$reject(static fn () => mission_diplome_save($pdo, $personal, 11, [
    'action' => 'profil', 'nom' => 'Amina', 'promotion' => 'abcd', 'email' => 'amina@example.com', 'visible' => '1',
]));
$reject(static fn () => mission_diplome_save($pdo, $personal, 11, [
    'action' => 'profil', 'nom' => 'Amina', 'promotion' => '2022', 'email' => 'pas-un-courriel', 'visible' => '1',
]));
$reject(static fn () => mission_diplome_save($pdo, 'autre-service', 11, [
    'action' => 'profil', 'nom' => 'Amina', 'promotion' => '2022', 'email' => 'amina@example.com',
]));
$reject(static fn () => mission_diplome_save($pdo, $staff, 1, [
    'action' => 'profil', 'nom' => 'Bureau', 'promotion' => '2020', 'email' => 'bureau@example.com', 'visible' => '1',
]));

$directory = mission_diplome_data($pdo, $personal, 11)['annuaire'];
$check(count($directory) === 1 && $directory[0]['email'] === 'amina@example.com', 'Seul le profil volontaire apparaît');
mission_diplome_save($pdo, $personal, 11, [
    'action' => 'profil', 'nom' => 'Amina Ben Salah', 'promotion' => '2022', 'email' => 'amina@example.com',
]);
$check(mission_diplome_data($pdo, $personal, 11)['annuaire'] === [], 'Retrait de consentement retire l’annuaire');

mission_diplome_save($pdo, $personal, 11, [
    'action' => 'enquete', 'situation' => 'En emploi',
]);
mission_diplome_save($pdo, $personal, 12, [
    'action' => 'enquete', 'situation' => 'En emploi',
]);
$reject(static fn () => mission_diplome_save($pdo, $personal, 11, [
    'action' => 'enquete', 'situation' => 'Situation inventée',
]));
$totals = mission_diplome_data($pdo, $staff, 1)['resultats'];
$check((int) ($totals['En emploi'] ?? 0) === 2, 'Totaux agrégés pour le bureau');
mission_diplome_save($pdo, $personal, 12, ['action' => 'retirer_reponse']);
$check((int) (mission_diplome_data($pdo, $staff, 1)['resultats']['En emploi'] ?? 0) === 1, 'Retrait de réponse');

mission_diplome_save($pdo, $personal, 11, [
    'action' => 'annonce', 'rubrique' => 'Offre d’emploi', 'titre' => 'Poste infirmier',
    'contenu' => 'Offre transmise pour validation.',
]);
mission_diplome_save($pdo, $staff, 1, [
    'action' => 'annonce', 'rubrique' => 'Formation complémentaire', 'titre' => 'Master santé',
    'contenu' => 'Session d’information ouverte aux anciens.',
]);
$pending = mission_diplome_data($pdo, $staff, 1)['annonces'];
$check(count($pending) === 2, 'Bureau voit les propositions');
$check(count(mission_diplome_data($pdo, $personal, 11)['annonces']) === 1, 'Diplômé ne voit que les annonces publiées');
$ref = '';
foreach ($pending as $item) {
    if ((int) $item['publiee'] === 0) {
        $ref = $item['reference_annonce'];
    }
}
$check($ref !== '', 'Proposition en attente trouvée');
mission_diplome_save($pdo, $staff, 1, ['action' => 'publier', 'reference_annonce' => $ref]);
$check(count(mission_diplome_data($pdo, $personal, 11)['annonces']) === 2, 'Publication rend l’annonce visible');
mission_diplome_save($pdo, $staff, 1, ['action' => 'retirer', 'reference_annonce' => $ref]);
$check(count(mission_diplome_data($pdo, $personal, 11)['annonces']) === 1, 'Retrait d’annonce');
$reject(static fn () => mission_diplome_save($pdo, $personal, 11, [
    'action' => 'publier', 'reference_annonce' => $ref,
]));
$reject(static fn () => mission_diplome_data($pdo, $personal, 0));
$reject(static fn () => mission_diplome_save($pdo, $personal, 11, [
    'action' => 'annonce', 'rubrique' => 'Rubrique inconnue', 'titre' => 'Titre', 'contenu' => 'Texte',
]));
$check(
    str_contains((string) file_get_contents(__DIR__ . '/../../public/accueil.php'), 'login.php?role=service%3Aespace-diplome')
    && str_contains((string) file_get_contents(__DIR__ . '/../../public/accueil.php'), 'login.php?role=service%3Apartenaires-de-stage'),
    'Entrées publiques discrètes présentes'
);
$check(
    str_contains((string) file_get_contents(__DIR__ . '/../../application/Services/missions_diplomes.php'), 'missions_diplomes.php?embed=1'),
    'Route embed enregistrée dans le bureau diplômés'
);

fwrite(STDOUT, "OK mission_diplome_test\n");
