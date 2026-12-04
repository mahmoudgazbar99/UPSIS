<?php
declare(strict_types=1);

/**
 * Desks for the institutional services that were still absent from the portal.
 * Names stay written in full. Each desk keeps a short fiche: who or what,
 * a useful detail, a nature, and a situation.
 */

function institutional_services_catalog(): array
{
    return [
        'ressources-humaines' => [
            'title' => 'Ressources humaines',
            'welcome' => 'Les personnes qui travaillent à l’université, leur fonction et leur situation.',
            'primary_label' => 'Nom complet',
            'detail_label' => 'Fonction',
            'note_label' => 'Note utile',
            'nature_label' => 'Type d’engagement',
            'situation_label' => 'Situation',
            'natures' => ['Permanent', 'Vacataire', 'Personnel administratif', 'Personnel technique'],
            'situations' => ['En poste', 'En congé', 'Départ prévu'],
        ],
        'comptabilite' => [
            'title' => 'Comptabilité',
            'welcome' => 'Une écriture lisible, avec son journal et sa situation, avant le grand livre complet.',
            'primary_label' => 'Libellé',
            'detail_label' => 'Montant et référence',
            'note_label' => 'Pièce ou observation',
            'nature_label' => 'Journal',
            'situation_label' => 'Situation',
            'natures' => ['Journal des achats', 'Journal des recettes', 'Journal de banque', 'Journal de caisse'],
            'situations' => ['Brouillon', 'À contrôler', 'Validée'],
        ],
        'gestion-du-magasin' => [
            'title' => 'Gestion du magasin',
            'welcome' => 'Articles, quantités et mouvements du magasin de l’établissement.',
            'primary_label' => 'Article',
            'detail_label' => 'Quantité',
            'note_label' => 'Bénéficiaire ou origine',
            'nature_label' => 'Mouvement',
            'situation_label' => 'Situation',
            'natures' => ['Entrée', 'Sortie', 'Retour'],
            'situations' => ['Demandé', 'Préparé', 'Remis'],
        ],
        'laboratoires-et-equipements' => [
            'title' => 'Laboratoires et équipements',
            'welcome' => 'Les équipements des laboratoires, leur emplacement et leur disponibilité.',
            'primary_label' => 'Équipement',
            'detail_label' => 'Emplacement',
            'note_label' => 'Observation',
            'nature_label' => 'Lieu',
            'situation_label' => 'Situation',
            'natures' => ['Laboratoire de soins', 'Laboratoire de sciences', 'Salle de travaux pratiques'],
            'situations' => ['Disponible', 'Réservé', 'En maintenance'],
        ],
        'service-technique-et-maintenance' => [
            'title' => 'Service technique et maintenance',
            'welcome' => 'Les demandes d’intervention, du signalement jusqu’à la réalisation.',
            'primary_label' => 'Lieu',
            'detail_label' => 'Demande',
            'note_label' => 'Précision',
            'nature_label' => 'Domaine',
            'situation_label' => 'Situation',
            'natures' => ['Bâtiment', 'Électricité', 'Climatisation', 'Équipement'],
            'situations' => ['Signalée', 'Planifiée', 'Réalisée'],
        ],
        'bibliotheque-et-ressources-numeriques' => [
            'title' => 'Bibliothèque et ressources numériques',
            'welcome' => 'Ouvrages et ressources numériques, avec leur disponibilité.',
            'primary_label' => 'Titre',
            'detail_label' => 'Auteur',
            'note_label' => 'Note de prêt ou d’accès',
            'nature_label' => 'Type de document',
            'situation_label' => 'Situation',
            'natures' => ['Ouvrage', 'Revue', 'Ressource numérique'],
            'situations' => ['Disponible', 'Emprunté', 'Réservé'],
        ],
        'informatique-et-systemes-dinformation' => [
            'title' => 'Informatique et systèmes d’information',
            'welcome' => 'Assistance, incidents et demandes de comptes utilisateurs.',
            'primary_label' => 'Sujet',
            'detail_label' => 'Système concerné',
            'note_label' => 'Description',
            'nature_label' => 'Nature',
            'situation_label' => 'Situation',
            'natures' => ['Assistance', 'Incident', 'Compte utilisateur'],
            'situations' => ['Ouvert', 'En cours', 'Résolu'],
        ],
        'qualite-evaluation-et-amelioration-continue' => [
            'title' => 'Qualité, évaluation et amélioration continue',
            'welcome' => 'Indicateurs, audits et actions d’amélioration à suivre simplement.',
            'primary_label' => 'Sujet',
            'detail_label' => 'Domaine',
            'note_label' => 'Constat ou prochaine étape',
            'nature_label' => 'Nature',
            'situation_label' => 'Situation',
            'natures' => ['Indicateur', 'Audit', 'Action d’amélioration'],
            'situations' => ['Ouvert', 'En suivi', 'Clôturé'],
        ],
        'direction-gouvernance-et-pilotage' => [
            'title' => 'Direction, gouvernance et pilotage institutionnel',
            'welcome' => 'Décisions, rapports et projets que la direction garde sous les yeux.',
            'primary_label' => 'Sujet',
            'detail_label' => 'Portée',
            'note_label' => 'Suite attendue',
            'nature_label' => 'Nature',
            'situation_label' => 'Situation',
            'natures' => ['Décision', 'Rapport', 'Projet'],
            'situations' => ['À examiner', 'En cours', 'Validée'],
        ],
        'candidats-et-futurs-etudiants' => [
            'title' => 'Candidats et futurs étudiants',
            'welcome' => 'Préinscriptions, pièces et suivi jusqu’à la décision d’admission.',
            'primary_label' => 'Nom complet',
            'detail_label' => 'Formation souhaitée',
            'note_label' => 'Pièce ou message',
            'nature_label' => 'Étape',
            'situation_label' => 'Situation',
            'natures' => ['Préinscription', 'Pièces justificatives', 'Convocation'],
            'situations' => ['Déposée', 'En examen', 'Décision rendue'],
        ],
        'diplomes-et-anciens-etudiants' => [
            'title' => 'Diplômés et anciens étudiants',
            'welcome' => 'Anciens étudiants qui choisissent de rester en lien avec l’université.',
            'primary_label' => 'Nom complet',
            'detail_label' => 'Promotion',
            'note_label' => 'Coordonnées ou souhait',
            'nature_label' => 'Intérêt',
            'situation_label' => 'Situation',
            'natures' => ['Annuaire', 'Formation complémentaire', 'Offre professionnelle'],
            'situations' => ['Inscrit volontairement', 'Coordonnées à jour', 'Enquête envoyée'],
        ],
    ];
}

function institutional_service(string $slug): ?array
{
    $catalog = institutional_services_catalog();
    if (!isset($catalog[$slug])) {
        return null;
    }
    $service = $catalog[$slug];
    $service['slug'] = $slug;
    return $service;
}

function institutional_service_count_label(int $count): string
{
    if ($count <= 0) {
        return 'Aucune fiche';
    }
    if ($count === 1) {
        return '1 fiche';
    }
    return $count . ' fiches';
}

function institutional_services_cards_html(array $counts = []): string
{
    $html = '';
    foreach (institutional_services_catalog() as $slug => $service) {
        $count = (int) ($counts[$slug] ?? 0);
        $html .= '<a class="app-card service-desk-card" href="service_institutionnel.php?embed=1&amp;service='
            . rawurlencode($slug) . '">';
        $html .= '<span class="service-desk-kicker">Bureau</span>';
        $html .= '<strong>' . institutional_service_escape((string) $service['title']) . '</strong>';
        $html .= '<p>' . institutional_service_escape((string) $service['welcome']) . '</p>';
        $html .= '<span class="service-desk-count">' . institutional_service_escape(institutional_service_count_label($count)) . '</span>';
        $html .= '</a>';
    }
    return $html;
}

function institutional_service_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** @param array<string, mixed> $input */
function institutional_service_validate(string $slug, array $input): array
{
    $service = institutional_service($slug);
    if ($service === null) {
        return ['service' => 'Ce service n’existe pas.'];
    }
    $errors = [];
    $title = trim((string) ($input['titre'] ?? ''));
    $detail = trim((string) ($input['detail'] ?? ''));
    $note = trim((string) ($input['complement'] ?? ''));
    $nature = trim((string) ($input['nature'] ?? ''));
    $situation = trim((string) ($input['statut'] ?? ''));
    if (mb_strlen($title) < 2 || mb_strlen($title) > 180) {
        $errors['titre'] = 'Indiquez un intitulé de 2 à 180 caractères.';
    }
    if (mb_strlen($detail) > 180) {
        $errors['detail'] = 'Le détail est trop long.';
    }
    if (mb_strlen($note) > 500) {
        $errors['complement'] = 'La note est trop longue.';
    }
    if (!in_array($nature, $service['natures'], true)) {
        $errors['nature'] = 'Choisissez une nature proposée.';
    }
    if (!in_array($situation, $service['situations'], true)) {
        $errors['statut'] = 'Choisissez une situation proposée.';
    }
    return $errors;
}

function institutional_services_ensure(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    $pdo = db();
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS service_fiche (
          id_fiche INT UNSIGNED NOT NULL AUTO_INCREMENT,
          service_slug VARCHAR(80) NOT NULL,
          titre VARCHAR(180) NOT NULL,
          detail VARCHAR(180) NOT NULL DEFAULT '',
          complement VARCHAR(500) NOT NULL DEFAULT '',
          nature VARCHAR(80) NOT NULL DEFAULT '',
          statut VARCHAR(40) NOT NULL DEFAULT '',
          created_by VARCHAR(160) NOT NULL DEFAULT '',
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id_fiche),
          KEY idx_service_fiche_slug (service_slug, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_service_fiche_slug ON service_fiche (service_slug, created_at)');
    $ready = true;
}

function institutional_services_counts(): array
{
    institutional_services_ensure();
    $counts = [];
    foreach (array_keys(institutional_services_catalog()) as $slug) {
        $counts[$slug] = 0;
    }
    $query = db()->query('SELECT service_slug, COUNT(*) AS total FROM service_fiche GROUP BY service_slug');
    foreach ($query->fetchAll() as $row) {
        $slug = (string) ($row['service_slug'] ?? '');
        if (isset($counts[$slug])) {
            $counts[$slug] = (int) $row['total'];
        }
    }
    return $counts;
}

function institutional_services_total(): int
{
    institutional_services_ensure();
    return (int) db()->query('SELECT COUNT(*) FROM service_fiche')->fetchColumn();
}

function institutional_service_page_window(int $total, int $page, int $perPage = 20): array
{
    $total = max(0, $total);
    $perPage = max(1, $perPage);
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, $page), $pages);
    $offset = ($page - 1) * $perPage;
    $shown = $total === 0 ? 0 : min($perPage, $total - $offset);
    return [
        'page' => $page,
        'pages' => $pages,
        'per_page' => $perPage,
        'offset' => $offset,
        'from' => $total === 0 ? 0 : $offset + 1,
        'to' => $offset + $shown,
        'total' => $total,
        'hidden' => max(0, $total - $shown),
    ];
}

function institutional_service_pager_html(string $slug, array $window): string
{
    if ((int) $window['total'] <= (int) $window['per_page']) {
        return '';
    }
    $address = 'service_institutionnel.php?embed=1&amp;service=' . rawurlencode($slug);
    $page = (int) $window['page'];
    $pages = (int) $window['pages'];
    $html = '<nav class="service-desk-pager" aria-label="Pages de fiches">';
    $html .= '<p>Fiches ' . (int) $window['from'] . ' à ' . (int) $window['to'] . ' sur ' . (int) $window['total'] . '</p>';
    $html .= '<div>';
    if ($page > 1) {
        $html .= '<a href="' . $address . '&amp;page=' . ($page - 1) . '">Plus récentes</a>';
    }
    if ($page < $pages) {
        $html .= '<a href="' . $address . '&amp;page=' . ($page + 1) . '">Plus anciennes</a>';
    }
    $html .= '</div></nav>';
    return $html;
}

function institutional_service_fiche_count(string $slug): int
{
    institutional_services_ensure();
    $query = db()->prepare('SELECT COUNT(*) FROM service_fiche WHERE service_slug = ?');
    $query->execute([$slug]);
    return (int) $query->fetchColumn();
}

function institutional_service_fiches(string $slug, int $offset, int $limit): array
{
    institutional_services_ensure();
    $offset = max(0, $offset);
    $limit = max(1, $limit);
    $query = db()->prepare(
        'SELECT id_fiche, titre, detail, complement, nature, statut, created_by, created_at
         FROM service_fiche WHERE service_slug = ? ORDER BY id_fiche DESC LIMIT ' . $limit . ' OFFSET ' . $offset
    );
    $query->execute([$slug]);
    return $query->fetchAll() ?: [];
}

/** @param array<string, string> $input */
function institutional_service_save(string $slug, array $input, string $actor): void
{
    institutional_services_ensure();
    $query = db()->prepare(
        'INSERT INTO service_fiche (service_slug, titre, detail, complement, nature, statut, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $query->execute([
        $slug,
        trim($input['titre']),
        trim($input['detail'] ?? ''),
        trim($input['complement'] ?? ''),
        trim($input['nature']),
        trim($input['statut']),
        mb_substr($actor, 0, 160),
    ]);
}

function institutional_service_update_situation(int $id, string $slug, string $situation): bool
{
    $service = institutional_service($slug);
    if ($service === null || !in_array($situation, $service['situations'], true) || $id <= 0) {
        return false;
    }
    institutional_services_ensure();
    $query = db()->prepare('UPDATE service_fiche SET statut = ? WHERE id_fiche = ? AND service_slug = ?');
    $query->execute([$situation, $id, $slug]);
    return $query->rowCount() > 0;
}
