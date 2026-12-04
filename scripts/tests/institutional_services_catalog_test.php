<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
require $root . '/application/support/institutional_services.php';

$failures = [];
$expect = static function (bool $ok, string $message) use (&$failures): void {
    if (!$ok) {
        $failures[] = $message;
    }
};

$catalog = institutional_services_catalog();
$expectedTitles = [
    'ressources-humaines' => 'Ressources humaines',
    'comptabilite' => 'Comptabilité',
    'gestion-du-magasin' => 'Gestion du magasin',
    'laboratoires-et-equipements' => 'Laboratoires et équipements',
    'service-technique-et-maintenance' => 'Service technique et maintenance',
    'bibliotheque-et-ressources-numeriques' => 'Bibliothèque et ressources numériques',
    'informatique-et-systemes-dinformation' => 'Informatique et systèmes d’information',
    'qualite-evaluation-et-amelioration-continue' => 'Qualité, évaluation et amélioration continue',
    'direction-gouvernance-et-pilotage' => 'Direction, gouvernance et pilotage institutionnel',
    'candidats-et-futurs-etudiants' => 'Candidats et futurs étudiants',
    'diplomes-et-anciens-etudiants' => 'Diplômés et anciens étudiants',
];

$expect(count($catalog) === count($expectedTitles), 'The catalog must list every missing service once.');
foreach ($expectedTitles as $slug => $title) {
    $expect(isset($catalog[$slug]), 'Missing service ' . $slug);
    $expect(($catalog[$slug]['title'] ?? '') === $title, 'Unexpected title for ' . $slug);
    $expect(strlen($slug) >= 12, 'Service address is too short: ' . $slug);
    $expect(count($catalog[$slug]['natures'] ?? []) >= 3, 'Natures missing for ' . $slug);
    $expect(count($catalog[$slug]['situations'] ?? []) >= 3, 'Situations missing for ' . $slug);
}

$forbidden = ['RH', 'CPT', 'MAG', 'LAB', 'STM', 'BIB', 'SSI', 'QUA', 'DIR', 'MOD-'];
$sources = [
    $root . '/application/support/institutional_services.php',
    $root . '/application/Services/services_institutionnels.php',
    $root . '/application/Services/service_institutionnel.php',
    $root . '/public/assets/institutional-services.css',
    $root . '/database/migrations/institutional_services_migration.sql',
];
foreach ($sources as $path) {
    $expect(is_file($path), 'Missing file ' . $path);
    if (!is_file($path)) {
        continue;
    }
    $source = (string) file_get_contents($path);
    foreach ($forbidden as $word) {
        $expect(
            preg_match('/\b' . preg_quote($word, '/') . '\b/u', $source) !== 1,
            $word . ' must not appear in ' . basename($path)
        );
    }
}

$cards = institutional_services_cards_html(['ressources-humaines' => 2]);
foreach ($expectedTitles as $slug => $title) {
    $expect(str_contains($cards, $title), 'Card missing ' . $title);
    $expect(str_contains($cards, 'service=' . rawurlencode($slug)), 'Link missing for ' . $slug);
}
$expect(str_contains($cards, '2 fiches'), 'The card should show how many fiches exist.');

$empty = institutional_service_validate('ressources-humaines', [
    'titre' => ' ',
    'detail' => '',
    'complement' => '',
    'nature' => 'Inconnu',
    'statut' => 'Inconnu',
]);
$expect(isset($empty['titre'], $empty['nature'], $empty['statut']), 'Empty or unknown values must be refused.');

$service = institutional_services_catalog()['ressources-humaines'];
$clean = institutional_service_validate('ressources-humaines', [
    'titre' => 'Amira Ben Ali',
    'detail' => 'Enseignante permanente',
    'complement' => 'Arrivée en septembre.',
    'nature' => $service['natures'][0],
    'statut' => $service['situations'][0],
]);
$expect($clean === [], 'A complete fiche must be accepted.');
$expect(institutional_service_validate('inconnu', ['titre' => 'Test', 'nature' => 'A', 'statut' => 'B']) !== [], 'Unknown service must be refused.');

$firstPage = institutional_service_page_window(95, 1, 20);
$expect($firstPage['from'] === 1 && $firstPage['to'] === 20 && $firstPage['pages'] === 5, 'The first page must show the newest twenty of ninety-five fiches.');
$expect($firstPage['hidden'] === 75, 'Fiches kept off the first page must be counted.');
$lastPage = institutional_service_page_window(95, 99, 20);
$expect($lastPage['page'] === 5 && $lastPage['from'] === 81 && $lastPage['to'] === 95, 'A page past the end must land on the oldest fiches.');
$emptyPage = institutional_service_page_window(0, 3, 20);
$expect($emptyPage['from'] === 0 && $emptyPage['pages'] === 1, 'An empty desk has a single empty page.');
$pager = institutional_service_pager_html('ressources-humaines', $firstPage);
$expect(str_contains($pager, 'sur 95'), 'The desk must say how many fiches exist in total.');
$expect(str_contains($pager, 'page=2'), 'Older fiches need a next page.');
$expect(institutional_service_pager_html('ressources-humaines', institutional_service_page_window(3, 1, 20)) === '', 'A short list does not need a pager.');
$deskSource = (string) file_get_contents($root . '/application/support/institutional_services.php');
$expect(!str_contains($deskSource, 'LIMIT 80'), 'The desk must not silently keep only eighty fiches.');

$routes = (string) file_get_contents($root . '/application/routes.php');
$expect(str_contains($routes, "'services_institutionnels.php'"), 'Hub route is missing.');
$expect(str_contains($routes, "'service_institutionnel.php'"), 'Service route is missing.');
$menu = (string) file_get_contents($root . '/application/Dashboard/index.php');
$expect(str_contains($menu, 'services_institutionnels.php?embed=1'), 'The dashboard menu must open the new services.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "institutional services catalog ok\n";
