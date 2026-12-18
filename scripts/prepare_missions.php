<?php
declare(strict_types=1);

// Explicit local setup only. No usable credentials or re-seeding during login.
if (PHP_SAPI !== 'cli') {
    exit;
}
require dirname(__DIR__) . '/application/bootstrap.php';
$pdo = db();
if (getenv('RENDER') === 'true' || getenv('DB_HOST') !== 'db'
    || $pdo->query('SELECT inet_server_addr()')->fetchColumn() !== gethostbyname('db')) {
    throw new RuntimeException('Base Docker locale requise.');
}
service_accounts_ensure();
$pdo->beginTransaction();
try {
    $pdo->exec('LOCK TABLE service_user IN SHARE ROW EXCLUSIVE MODE');
    $exists = $pdo->prepare('SELECT 1 FROM service_user WHERE service_slug = ?');
    $insert = $pdo->prepare('INSERT INTO service_user (service_slug, username, nom, password, active) VALUES (?, ?, ?, ?, 0)');
    $created = 0;
    foreach (array_keys(service_account_catalog()) as $slug) {
        $exists->execute([$slug]);
        if (!$exists->fetchColumn()) {
            $insert->execute([$slug, 'mission.' . $slug, '', '!']);
            $created++;
        }
    }
    $pdo->commit();
    echo "Missions à attribuer ajoutées : $created\n";
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}
