<?php
declare(strict_types=1);

/** Separate self-service and staff missions even when they belong to the same department. */
function mission_profiles(): array
{
    return [
        'administration-et-finances' => ['Administration et finances', 'Suivez les budgets et les demandes de dépense.', 'missions_administratives'],
        'secretariat-general' => ['Secrétariat général', 'Suivez les dossiers administratifs et financiers.', 'missions_administratives'],
        'direction-pedagogique' => ['Direction pédagogique', 'Consultez les indicateurs et suivez les enseignements.', 'missions_academiques'],
        'personnel' => ['Personnel administratif et technique', 'Suivez vos demandes personnelles et vos congés.', 'missions_administratives'],
        'conseils-et-commissions' => ['Membre des conseils et commissions', 'Retrouvez vos convocations et les travaux de votre instance.', 'missions_gouvernance'],
        'partenaires-de-stage' => ['Partenaires et établissements de stage', 'Déclarez vos capacités d’accueil et suivez leur traitement.', 'missions_academiques'],
        'espace-diplome' => ['Espace personnel des diplômés', 'Gérez votre participation à l’annuaire et consultez les opportunités.', 'missions_diplomes'],
    ];
}

/** The same map drives navigation and the server-side route boundary. */
function mission_links(string $slug): array
{
    if (!isset(service_account_catalog()[$slug])) {
        return [];
    }
    $links = match ($slug) {
        'ressources-humaines' => ['missions_administratives' => 'Congés et dépenses'],
        'comptabilite' => ['missions_administratives' => 'Engagements transmis'],
        'personnel' => ['missions_ressources' => 'Bibliothèque et assistance informatique'],
        'gestion-du-magasin', 'laboratoires-et-equipements', 'service-technique-et-maintenance'
            => ['missions_logistiques' => 'Interventions et pièces'],
        'bibliotheque-et-ressources-numeriques', 'informatique-et-systemes-dinformation'
            => ['missions_ressources' => 'Demandes des utilisateurs'],
        'direction-gouvernance-et-pilotage', 'qualite-evaluation-et-amelioration-continue'
            => ['missions_gouvernance' => 'Suivi des instances et de la qualité'],
        'diplomes-et-anciens-etudiants' => ['missions_diplomes' => 'Réseau des diplômés'],
        default => [],
    };
    if (!in_array($slug, ['espace-diplome', 'partenaires-de-stage', 'conseils-et-commissions'], true)) {
        $links['demandes_services'] = 'Demandes et notifications';
    }
    return $links;
}

/**
 * Resolve the active mission for a service account or an administrator preview.
 *
 * @param list<string> $allowed
 * @return array{0:string,1:int}
 */
function mission_operator(array $allowed): array
{
    require_login();
    if (is_admin()) {
        $slug = (string) ($_GET['service'] ?? $_POST['service'] ?? '');
        if ($slug === '' || !in_array($slug, $allowed, true)) {
            $slug = $allowed[0] ?? '';
        }
        // Admin sessions do not always carry admin_id; the desk must still open.
        $id = (int) ($_SESSION['admin_id'] ?? 0);
        if ($slug === '') {
            http_response_code(403);
            exit('Accès réservé à l’administrateur ou au service concerné.');
        }
        return [$slug, $id > 0 ? $id : 1];
    }
    if (is_service() && current_service_id() > 0 && in_array(current_service_slug(), $allowed, true)) {
        return [current_service_slug(), current_service_id()];
    }
    http_response_code(403);
    exit('Accès réservé au service concerné.');
}

function mission_route_allowed(string $slug, string $script): bool
{
    if (!isset(service_account_catalog()[$slug])) {
        return false;
    }
    if (in_array($script, ['index.php', 'account_status.php', 'logout.php', 'brand_logo.php', 'accueil.php', 'services_institutionnels.php'], true)) {
        return true;
    }
    require_once app_path('support/institutional_services.php');
    if (isset(institutional_services_catalog()[$slug]) && in_array($script, ['operations_metier.php', 'service_institutionnel.php'], true)) {
        return true; // Individual pages also enforce the requested slug.
    }
    if ($slug === 'candidats-et-futurs-etudiants' && in_array($script, [
        'admission_candidat.php', 'admission_formulaire.php', 'admission_document_file.php',
        'admission_tests.php', 'admission_entretiens.php', 'admission_campagnes.php', 'admission_config.php',
    ], true)) {
        return true;
    }
    return $script === parse_url(service_desk_href($slug), PHP_URL_PATH)
        || in_array($script, array_map(static fn(string $key): string => $key . '.php', array_keys(mission_links($slug))), true);
}
