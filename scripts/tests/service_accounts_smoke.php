<?php
declare(strict_types=1);

$_SERVER['SCRIPT_NAME'] = '/login.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'off';

require dirname(__DIR__, 2) . '/application/bootstrap.php';

service_accounts_ensure();
$catalog = service_account_catalog();
$required = [
    'ressources-humaines',
    'direction-pedagogique',
    'administration-et-finances',
    'espace-diplome',
    'partenaires-de-stage',
];
foreach ($required as $slug) {
    if (!isset($catalog[$slug])) {
        fwrite(STDERR, "missing mission {$slug}\n");
        exit(1);
    }
}
if (!mission_route_allowed('ressources-humaines', 'operations_metier.php')
    || mission_route_allowed('ressources-humaines', 'finance.php')
    || !mission_route_allowed('direction-pedagogique', 'missions_academiques.php')) {
    fwrite(STDERR, "mission route map failed\n");
    exit(1);
}
echo 'ok missions=' . count($catalog) . "\n";
