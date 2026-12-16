<?php
declare(strict_types=1);

/**
 * One personal account per institutional service.
 * The visible name is always the full French title.
 */

function service_account_catalog(): array
{
    require_once app_path('support/institutional_services.php');
    $catalog = [];
    foreach (institutional_services_catalog() as $slug => $service) {
        $catalog[$slug] = [
            'title' => (string) $service['title'],
            'welcome' => (string) $service['welcome'],
        ];
    }
    $catalog['examens-et-resultats'] = [
        'title' => 'Examens et résultats',
        'welcome' => 'Planifier une épreuve sans occuper deux fois la même salle.',
    ];
    return $catalog;
}

/** @return list<array{slug:string,username:string,password:string,nom:string}> */
function service_account_starters(): array
{
    return [
        ['slug' => 'ressources-humaines', 'username' => 'ressources.humaines', 'password' => 'Bureau-Humaines-2026', 'nom' => 'Ressources humaines'],
        ['slug' => 'comptabilite', 'username' => 'comptabilite', 'password' => 'Bureau-Compta-2026', 'nom' => 'Comptabilité'],
        ['slug' => 'gestion-du-magasin', 'username' => 'magasin', 'password' => 'Bureau-Magasin-2026', 'nom' => 'Gestion du magasin'],
        ['slug' => 'laboratoires-et-equipements', 'username' => 'laboratoires', 'password' => 'Bureau-Laboratoires-2026', 'nom' => 'Laboratoires et équipements'],
        ['slug' => 'service-technique-et-maintenance', 'username' => 'maintenance', 'password' => 'Bureau-Maintenance-2026', 'nom' => 'Service technique et maintenance'],
        ['slug' => 'bibliotheque-et-ressources-numeriques', 'username' => 'bibliotheque', 'password' => 'Bureau-Bibliotheque-2026', 'nom' => 'Bibliothèque et ressources numériques'],
        ['slug' => 'informatique-et-systemes-dinformation', 'username' => 'informatique', 'password' => 'Bureau-Informatique-2026', 'nom' => 'Informatique et systèmes d’information'],
        ['slug' => 'qualite-evaluation-et-amelioration-continue', 'username' => 'qualite', 'password' => 'Bureau-Qualite-2026', 'nom' => 'Qualité, évaluation et amélioration continue'],
        ['slug' => 'direction-gouvernance-et-pilotage', 'username' => 'direction', 'password' => 'Bureau-Direction-2026', 'nom' => 'Direction, gouvernance et pilotage institutionnel'],
        ['slug' => 'candidats-et-futurs-etudiants', 'username' => 'candidats', 'password' => 'Bureau-Candidats-2026', 'nom' => 'Candidats et futurs étudiants'],
        ['slug' => 'diplomes-et-anciens-etudiants', 'username' => 'diplomes', 'password' => 'Bureau-Diplomes-2026', 'nom' => 'Diplômés et anciens étudiants'],
        ['slug' => 'examens-et-resultats', 'username' => 'examens', 'password' => 'Bureau-Examens-2026', 'nom' => 'Examens et résultats'],
    ];
}

function service_accounts_ensure(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    $ready = true;
    $pdo = db();
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS service_user (
          id_service INT UNSIGNED NOT NULL AUTO_INCREMENT,
          service_slug VARCHAR(80) NOT NULL,
          username VARCHAR(80) NOT NULL,
          nom VARCHAR(160) NOT NULL DEFAULT '',
          password VARCHAR(255) NOT NULL,
          active TINYINT(1) NOT NULL DEFAULT 1,
          auth_generation INT UNSIGNED NOT NULL DEFAULT 1,
          PRIMARY KEY (id_service),
          UNIQUE KEY uq_service_username (username),
          KEY idx_service_slug (service_slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $exists = $pdo->prepare('SELECT id_service FROM service_user WHERE username = ? LIMIT 1');
    $insert = $pdo->prepare(
        'INSERT INTO service_user (service_slug, username, nom, password, active, auth_generation)
         VALUES (?, ?, ?, ?, 1, 1)'
    );
    foreach (service_account_starters() as $starter) {
        $exists->execute([$starter['username']]);
        if ($exists->fetch()) {
            continue;
        }
        $insert->execute([
            $starter['slug'],
            $starter['username'],
            $starter['nom'],
            password_hash($starter['password'], PASSWORD_DEFAULT),
        ]);
    }
}

function is_service(): bool
{
    return ($_SESSION['user_role'] ?? '') === 'service';
}

function current_service_id(): int
{
    return (int) ($_SESSION['service_id'] ?? 0);
}

function current_service_slug(): string
{
    return (string) ($_SESSION['service_slug'] ?? '');
}

/** @return array{slug:string,title:string,welcome:string,nom:string} */
function service_session_profile(): array
{
    $slug = current_service_slug();
    $catalog = service_account_catalog();
    $service = $catalog[$slug] ?? ['title' => 'Service', 'welcome' => ''];
    $nom = $service['title'];
    try {
        service_accounts_ensure();
        $statement = db()->prepare('SELECT nom FROM service_user WHERE id_service = ? LIMIT 1');
        $statement->execute([current_service_id()]);
        $stored = trim((string) $statement->fetchColumn());
        if ($stored !== '') {
            $nom = $stored;
        }
    } catch (Throwable $exception) {
        $nom = $service['title'];
    }
    return [
        'slug' => $slug,
        'title' => (string) $service['title'],
        'welcome' => (string) $service['welcome'],
        'nom' => $nom,
    ];
}

function service_desk_href(string $slug): string
{
    if ($slug === 'examens-et-resultats') {
        return 'examens_sessions.php?embed=1';
    }
    if ($slug === 'candidats-et-futurs-etudiants') {
        return 'admissions.php?embed=1';
    }
    return 'operations_metier.php?embed=1&service=' . rawurlencode($slug);
}

function service_account_authenticate(string $slug, string $username, string $password): ?array
{
    if ($slug === '' || !isset(service_account_catalog()[$slug])) {
        return null;
    }
    service_accounts_ensure();
    $statement = db()->prepare(
        'SELECT id_service, service_slug, password, auth_generation
         FROM service_user
         WHERE username = ? AND service_slug = ? AND active = 1
         LIMIT 1'
    );
    $statement->execute([strtolower(trim($username)), $slug]);
    $account = $statement->fetch();
    if (!$account || !password_verify($password, (string) $account['password'])) {
        return null;
    }
    return $account;
}

function account_screen_href(string $path, array $query = []): string
{
    $embedded = ($_GET['embed'] ?? '') === '1'
        || (($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'iframe');
    if ($embedded) {
        $query['embed'] = '1';
    }
    $qs = http_build_query($query);
    return $path . ($qs !== '' ? '?' . $qs : '');
}

/** @return list<array{account_id:int,login:string,detail:string}> */
function service_account_rows(): array
{
    service_accounts_ensure();
    $catalog = service_account_catalog();
    $rows = db()->query('SELECT id_service AS account_id, username AS login, service_slug AS detail FROM service_user ORDER BY username')->fetchAll();
    foreach ($rows as &$row) {
        $row['account_id'] = (int) $row['account_id'];
        $row['detail'] = (string) ($catalog[$row['detail']]['title'] ?? $row['detail']);
    }
    unset($row);
    return $rows;
}

function require_service_desk(string $slug): void
{
    require_login();
    if (is_admin()) {
        return;
    }
    if (!is_service() || !hash_equals(current_service_slug(), $slug)) {
        http_response_code(403);
        exit('Ce bureau est réservé au service concerné.');
    }
}

function require_service_hub(): void
{
    require_login();
    if (is_admin()) {
        return;
    }
    if (is_service()) {
        header('Location: ' . service_desk_href(current_service_slug()));
        exit;
    }
    http_response_code(403);
    exit('Accès réservé à l’administrateur.');
}
