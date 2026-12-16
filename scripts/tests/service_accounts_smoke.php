<?php
declare(strict_types=1);

$_SERVER['SCRIPT_NAME'] = '/login.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'off';

require dirname(__DIR__, 2) . '/application/bootstrap.php';

service_accounts_ensure();
$ok = service_account_authenticate('ressources-humaines', 'ressources.humaines', 'Bureau-Humaines-2026');
$blocked = service_account_authenticate('comptabilite', 'ressources.humaines', 'Bureau-Humaines-2026');
$count = (int) db()->query('SELECT COUNT(*) FROM service_user')->fetchColumn();

if ($ok === null || $blocked !== null || $count < 12) {
    fwrite(STDERR, "service account smoke failed count={$count}\n");
    exit(1);
}

echo "ok id=" . (int) $ok['id_service'] . " count={$count}\n";
