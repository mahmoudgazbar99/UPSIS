<?php
declare(strict_types=1);

require_once __DIR__ . '/cdc_operations.php';

function cdc_store_ensure(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    $pdo = db();
    $tables = [
        "CREATE TABLE IF NOT EXISTS personnel_membre (
          id_membre INT UNSIGNED NOT NULL AUTO_INCREMENT,
          nom VARCHAR(80) NOT NULL,
          prenom VARCHAR(80) NOT NULL,
          fonction VARCHAR(120) NOT NULL,
          engagement VARCHAR(40) NOT NULL,
          situation VARCHAR(40) NOT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id_membre)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS personnel_conge (
          id_conge INT UNSIGNED NOT NULL AUTO_INCREMENT,
          id_membre INT UNSIGNED NOT NULL,
          date_debut DATE NOT NULL,
          date_fin DATE NOT NULL,
          motif VARCHAR(255) NOT NULL,
          statut VARCHAR(20) NOT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id_conge)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS comptabilite_ecriture (
          id_ecriture INT UNSIGNED NOT NULL AUTO_INCREMENT,
          journal VARCHAR(80) NOT NULL,
          libelle VARCHAR(180) NOT NULL,
          montant DECIMAL(12,3) NOT NULL,
          compte_debit VARCHAR(80) NOT NULL,
          compte_credit VARCHAR(80) NOT NULL,
          statut VARCHAR(20) NOT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id_ecriture)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS magasin_article (
          id_article INT UNSIGNED NOT NULL AUTO_INCREMENT,
          code VARCHAR(40) NOT NULL,
          nom VARCHAR(160) NOT NULL,
          unite VARCHAR(20) NOT NULL,
          seuil INT UNSIGNED NOT NULL DEFAULT 0,
          quantite INT NOT NULL DEFAULT 0,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id_article),
          UNIQUE KEY uq_magasin_article_code (code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS magasin_mouvement (
          id_mouvement INT UNSIGNED NOT NULL AUTO_INCREMENT,
          id_article INT UNSIGNED NOT NULL,
          nature VARCHAR(20) NOT NULL,
          quantite INT UNSIGNED NOT NULL,
          beneficiaire VARCHAR(160) NOT NULL DEFAULT '',
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id_mouvement)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS laboratoire_equipement (
          id_equipement INT UNSIGNED NOT NULL AUTO_INCREMENT,
          nom VARCHAR(160) NOT NULL,
          lieu VARCHAR(120) NOT NULL,
          situation VARCHAR(40) NOT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id_equipement)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS laboratoire_reservation (
          id_reservation INT UNSIGNED NOT NULL AUTO_INCREMENT,
          id_equipement INT UNSIGNED NOT NULL,
          debut TIMESTAMP NOT NULL,
          fin TIMESTAMP NOT NULL,
          motif VARCHAR(255) NOT NULL,
          PRIMARY KEY (id_reservation)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS maintenance_intervention (
          id_intervention INT UNSIGNED NOT NULL AUTO_INCREMENT,
          lieu VARCHAR(160) NOT NULL,
          domaine VARCHAR(40) NOT NULL,
          demande VARCHAR(500) NOT NULL,
          situation VARCHAR(20) NOT NULL,
          rapport VARCHAR(1000) NOT NULL DEFAULT '',
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id_intervention)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS bibliotheque_document (
          id_document INT UNSIGNED NOT NULL AUTO_INCREMENT,
          titre VARCHAR(180) NOT NULL,
          auteur VARCHAR(160) NOT NULL,
          type_document VARCHAR(40) NOT NULL,
          situation VARCHAR(20) NOT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id_document)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS bibliotheque_pret (
          id_pret INT UNSIGNED NOT NULL AUTO_INCREMENT,
          id_document INT UNSIGNED NOT NULL,
          lecteur VARCHAR(160) NOT NULL,
          date_pret DATE NOT NULL,
          date_retour DATE DEFAULT NULL,
          PRIMARY KEY (id_pret)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS informatique_incident (
          id_incident INT UNSIGNED NOT NULL AUTO_INCREMENT,
          sujet VARCHAR(180) NOT NULL,
          systeme VARCHAR(120) NOT NULL,
          nature VARCHAR(40) NOT NULL,
          situation VARCHAR(20) NOT NULL,
          resolution VARCHAR(1000) NOT NULL DEFAULT '',
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id_incident)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS qualite_action (
          id_action INT UNSIGNED NOT NULL AUTO_INCREMENT,
          sujet VARCHAR(180) NOT NULL,
          domaine VARCHAR(120) NOT NULL,
          nature VARCHAR(40) NOT NULL,
          echeance DATE NOT NULL,
          situation VARCHAR(20) NOT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id_action)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS direction_decision (
          id_decision INT UNSIGNED NOT NULL AUTO_INCREMENT,
          sujet VARCHAR(180) NOT NULL,
          portee VARCHAR(160) NOT NULL,
          nature VARCHAR(40) NOT NULL,
          situation VARCHAR(20) NOT NULL,
          suite VARCHAR(500) NOT NULL DEFAULT '',
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id_decision)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS diplome_ancien (
          id_ancien INT UNSIGNED NOT NULL AUTO_INCREMENT,
          nom VARCHAR(160) NOT NULL,
          promotion CHAR(4) NOT NULL,
          interet VARCHAR(80) NOT NULL,
          email VARCHAR(150) NOT NULL,
          situation VARCHAR(40) NOT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id_ancien),
          UNIQUE KEY uq_diplome_ancien_email (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS examen_session (
          id_session INT UNSIGNED NOT NULL AUTO_INCREMENT,
          matiere VARCHAR(160) NOT NULL,
          salle VARCHAR(80) NOT NULL,
          debut TIMESTAMP NOT NULL,
          fin TIMESTAMP NOT NULL,
          statut VARCHAR(20) NOT NULL DEFAULT 'Ouverte',
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id_session)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS personnel_contrat (
          id_contrat INT UNSIGNED NOT NULL AUTO_INCREMENT,
          id_membre INT UNSIGNED NOT NULL,
          nature VARCHAR(40) NOT NULL,
          date_debut DATE NOT NULL,
          date_fin DATE NOT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id_contrat)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS personnel_remuneration (
          id_element INT UNSIGNED NOT NULL AUTO_INCREMENT,
          id_membre INT UNSIGNED NOT NULL,
          libelle VARCHAR(160) NOT NULL,
          periode CHAR(7) NOT NULL,
          montant DECIMAL(12,3) NOT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id_element)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS magasin_inventaire (
          id_inventaire INT UNSIGNED NOT NULL AUTO_INCREMENT,
          id_article INT UNSIGNED NOT NULL,
          quantite_systeme INT NOT NULL,
          quantite_comptee INT NOT NULL,
          ecart INT NOT NULL,
          motif VARCHAR(500) NOT NULL DEFAULT '',
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id_inventaire)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS bibliotheque_reservation (
          id_reservation INT UNSIGNED NOT NULL AUTO_INCREMENT,
          id_document INT UNSIGNED NOT NULL,
          lecteur VARCHAR(160) NOT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id_reservation)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS bibliotheque_licence (
          id_licence INT UNSIGNED NOT NULL AUTO_INCREMENT,
          titre VARCHAR(180) NOT NULL,
          debut DATE NOT NULL,
          fin DATE NOT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id_licence)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS qualite_dossier (
          id_piece INT UNSIGNED NOT NULL AUTO_INCREMENT,
          reference_critere VARCHAR(40) NOT NULL,
          intitule VARCHAR(180) NOT NULL,
          situation VARCHAR(20) NOT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id_piece)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
    foreach ($tables as $sql) {
        $pdo->exec($sql);
    }
    $statusColumn = $pdo->query("SHOW COLUMNS FROM examen_session LIKE 'statut'")->fetch();
    if (!$statusColumn) {
        $pdo->exec("ALTER TABLE examen_session ADD COLUMN statut VARCHAR(20) NOT NULL DEFAULT 'Ouverte'");
    }
    $ready = true;
}

function cdc_store_moment(string $value): string
{
    return str_replace('T', ' ', trim($value));
}

/** @param array<string, mixed> $input */
function cdc_store_handle(string $slug, array $input): array
{
    cdc_store_ensure();
    $action = (string) ($input['action'] ?? '');
    return match ($slug) {
        'ressources-humaines' => match ($action) {
            'conge' => cdc_store_leave($input),
            'contrat' => cdc_store_contract($input),
            'remuneration' => cdc_store_pay($input),
            default => cdc_store_member($input),
        },
        'comptabilite' => cdc_store_entry($input),
        'gestion-du-magasin' => match ($action) {
            'mouvement' => cdc_store_movement($input),
            'inventaire' => cdc_store_inventory($input),
            default => cdc_store_article($input),
        },
        'laboratoires-et-equipements' => $action === 'reservation' ? cdc_store_reservation($input) : cdc_store_equipment($input),
        'service-technique-et-maintenance' => cdc_store_intervention($input),
        'bibliotheque-et-ressources-numeriques' => match ($action) {
            'retour' => cdc_store_return($input),
            'pret' => cdc_store_loan($input),
            'reservation' => cdc_store_hold($input),
            'licence' => cdc_store_licence($input),
            default => cdc_store_document($input),
        },
        'informatique-et-systemes-dinformation' => cdc_store_incident($input),
        'qualite-evaluation-et-amelioration-continue' => $action === 'dossier' ? cdc_store_accreditation($input) : cdc_store_quality($input),
        'direction-gouvernance-et-pilotage' => cdc_store_decision($input),
        'diplomes-et-anciens-etudiants' => cdc_store_graduate($input),
        default => ['service' => 'Ce bureau n’a pas encore d’opération propre.'],
    };
}

function cdc_store_rows(string $slug): array
{
    cdc_store_ensure();
    $sql = match ($slug) {
        'ressources-humaines' => 'SELECT id_membre, nom, prenom, fonction, engagement, situation FROM personnel_membre ORDER BY id_membre DESC LIMIT 30',
        'comptabilite' => 'SELECT id_ecriture, journal, libelle, montant, compte_debit, compte_credit, statut FROM comptabilite_ecriture ORDER BY id_ecriture DESC LIMIT 30',
        'gestion-du-magasin' => 'SELECT id_article, code, nom, unite, seuil, quantite FROM magasin_article ORDER BY nom LIMIT 40',
        'laboratoires-et-equipements' => 'SELECT id_equipement, nom, lieu, situation FROM laboratoire_equipement ORDER BY nom LIMIT 40',
        'service-technique-et-maintenance' => 'SELECT id_intervention, lieu, domaine, demande, situation, rapport FROM maintenance_intervention ORDER BY id_intervention DESC LIMIT 30',
        'bibliotheque-et-ressources-numeriques' => 'SELECT id_document, titre, auteur, type_document, situation FROM bibliotheque_document ORDER BY titre LIMIT 40',
        'informatique-et-systemes-dinformation' => 'SELECT id_incident, sujet, systeme, nature, situation, resolution FROM informatique_incident ORDER BY id_incident DESC LIMIT 30',
        'qualite-evaluation-et-amelioration-continue' => 'SELECT id_action, sujet, domaine, nature, echeance, situation FROM qualite_action ORDER BY echeance LIMIT 30',
        'direction-gouvernance-et-pilotage' => 'SELECT id_decision, sujet, portee, nature, situation, suite FROM direction_decision ORDER BY id_decision DESC LIMIT 30',
        'diplomes-et-anciens-etudiants' => 'SELECT id_ancien, nom, promotion, interet, email, situation FROM diplome_ancien ORDER BY nom LIMIT 40',
        default => '',
    };
    if ($sql === '') {
        return [];
    }
    $rows = db()->query($sql)->fetchAll() ?: [];
    if ($slug === 'laboratoires-et-equipements') {
        foreach (db()->query('SELECT motif, debut, fin FROM laboratoire_reservation ORDER BY debut DESC LIMIT 20')->fetchAll() ?: [] as $booking) {
            $rows[] = [
                'id_equipement' => 0,
                'nom' => 'Réservation · ' . (string) $booking['motif'],
                'lieu' => (string) $booking['debut'] . ' → ' . (string) $booking['fin'],
                'situation' => 'Réservée',
            ];
        }
    }
    return $rows;
}

function cdc_store_operation_counts(): array
{
    cdc_store_ensure();
    $tables = [
        'ressources-humaines' => ['personnel_membre', 'personnel_conge', 'personnel_contrat', 'personnel_remuneration'],
        'comptabilite' => ['comptabilite_ecriture'],
        'gestion-du-magasin' => ['magasin_article', 'magasin_mouvement', 'magasin_inventaire'],
        'laboratoires-et-equipements' => ['laboratoire_equipement', 'laboratoire_reservation'],
        'service-technique-et-maintenance' => ['maintenance_intervention'],
        'bibliotheque-et-ressources-numeriques' => ['bibliotheque_document', 'bibliotheque_pret', 'bibliotheque_reservation', 'bibliotheque_licence'],
        'informatique-et-systemes-dinformation' => ['informatique_incident'],
        'qualite-evaluation-et-amelioration-continue' => ['qualite_action', 'qualite_dossier'],
        'direction-gouvernance-et-pilotage' => ['direction_decision'],
        'diplomes-et-anciens-etudiants' => ['diplome_ancien'],
        'candidats-et-futurs-etudiants' => [],
    ];
    $counts = [];
    foreach ($tables as $slug => $names) {
        $total = 0;
        foreach ($names as $name) {
            $total += (int) db()->query('SELECT COUNT(*) FROM ' . $name)->fetchColumn();
        }
        $counts[$slug] = $total;
    }
    if (db_table_exists(db(), 'admission_application')) {
        $counts['candidats-et-futurs-etudiants'] = (int) db()->query('SELECT COUNT(*) FROM admission_application')->fetchColumn();
    }
    return $counts;
}

/** @param array<string, mixed> $input */
function cdc_store_member(array $input): array
{
    $nom = trim((string) ($input['nom'] ?? ''));
    $prenom = trim((string) ($input['prenom'] ?? ''));
    $fonction = trim((string) ($input['fonction'] ?? ''));
    $engagement = trim((string) ($input['engagement'] ?? ''));
    if (mb_strlen($nom) < 2 || mb_strlen($prenom) < 2 || mb_strlen($fonction) < 2) {
        return ['nom' => 'Indiquez le nom, le prénom et la fonction.'];
    }
    if (!in_array($engagement, ['Permanent', 'Vacataire', 'Personnel administratif', 'Personnel technique'], true)) {
        return ['engagement' => 'Choisissez le type d’engagement.'];
    }
    db()->prepare('INSERT INTO personnel_membre (nom, prenom, fonction, engagement, situation) VALUES (?, ?, ?, ?, ?)')
        ->execute([$nom, $prenom, $fonction, $engagement, 'En poste']);
    return [];
}

/** @param array<string, mixed> $input */
function cdc_store_leave(array $input): array
{
    $id = (int) ($input['id_membre'] ?? 0);
    $member = db()->prepare('SELECT id_membre, situation FROM personnel_membre WHERE id_membre = ?');
    $member->execute([$id]);
    if (!$member->fetch()) {
        return ['id_membre' => 'Choisissez une personne déjà enregistrée.'];
    }
    $approved = db()->prepare("SELECT date_debut, date_fin FROM personnel_conge WHERE id_membre = ? AND statut = 'accepté'");
    $approved->execute([$id]);
    $accepted = $approved->fetchAll() ?: [];
    $leave = [
        'date_debut' => (string) ($input['date_debut'] ?? ''),
        'date_fin' => (string) ($input['date_fin'] ?? ''),
        'motif' => (string) ($input['motif'] ?? ''),
    ];
    $errors = cdc_leave_errors($leave, $accepted);
    if ($errors !== []) {
        return $errors;
    }
    db()->prepare('INSERT INTO personnel_conge (id_membre, date_debut, date_fin, motif, statut) VALUES (?, ?, ?, ?, ?)')
        ->execute([$id, $leave['date_debut'], $leave['date_fin'], trim($leave['motif']), 'accepté']);
    $current = $accepted;
    $current[] = ['date_debut' => $leave['date_debut'], 'date_fin' => $leave['date_fin']];
    $situation = cdc_person_situation($current, date('Y-m-d'));
    db()->prepare('UPDATE personnel_membre SET situation = ? WHERE id_membre = ?')->execute([$situation, $id]);
    return [];
}

/** @param array<string, mixed> $input */
function cdc_store_entry(array $input): array
{
    if (!empty($input['id_ecriture'])) {
        $current = db()->prepare('SELECT statut FROM comptabilite_ecriture WHERE id_ecriture = ?');
        $current->execute([(int) $input['id_ecriture']]);
        $row = $current->fetch() ?: [];
        if (cdc_entry_locked($row)) {
            return ['statut' => 'Une écriture validée ne se modifie pas. Passez une écriture contraire.'];
        }
    }
    $errors = cdc_entry_errors($input);
    if ($errors !== []) {
        return $errors;
    }
    $amount = str_replace(',', '.', trim((string) $input['montant']));
    db()->prepare('INSERT INTO comptabilite_ecriture (journal, libelle, montant, compte_debit, compte_credit, statut) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([
            trim((string) $input['journal']),
            trim((string) $input['libelle']),
            $amount,
            trim((string) $input['compte_debit']),
            trim((string) $input['compte_credit']),
            'Validée',
        ]);
    return [];
}

/** @param array<string, mixed> $input */
function cdc_store_article(array $input): array
{
    $code = strtoupper(trim((string) ($input['code'] ?? '')));
    $name = trim((string) ($input['nom'] ?? ''));
    if (!preg_match('/^[A-Z0-9-]{2,40}$/', $code) || mb_strlen($name) < 2) {
        return ['code' => 'Indiquez un code d’article et son nom.'];
    }
    $exists = db()->prepare('SELECT id_article FROM magasin_article WHERE code = ?');
    $exists->execute([$code]);
    if ($exists->fetch()) {
        return ['code' => 'Ce code d’article existe déjà.'];
    }
    db()->prepare('INSERT INTO magasin_article (code, nom, unite, seuil, quantite) VALUES (?, ?, ?, ?, 0)')
        ->execute([$code, $name, trim((string) ($input['unite'] ?? 'unité')) ?: 'unité', max(0, (int) ($input['seuil'] ?? 0))]);
    return [];
}

/** @param array<string, mixed> $input */
function cdc_store_movement(array $input): array
{
    $id = (int) ($input['id_article'] ?? 0);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        cdc_store_guard('magasin-article-' . $id);
        $article = $pdo->prepare('SELECT id_article, quantite FROM magasin_article WHERE id_article = ?');
        $article->execute([$id]);
        $row = $article->fetch();
        if (!$row) {
            $pdo->rollBack();
            return ['id_article' => 'Choisissez un article.'];
        }
        $seen = (int) $row['quantite'];
        $result = cdc_stock_apply($seen, (string) ($input['nature'] ?? ''), (int) ($input['quantite'] ?? 0), (string) ($input['beneficiaire'] ?? ''));
        if ($result['errors'] !== []) {
            $pdo->rollBack();
            return $result['errors'];
        }
        $update = $pdo->prepare('UPDATE magasin_article SET quantite = ? WHERE id_article = ? AND quantite = ?');
        $update->execute([$result['quantity'], $id, $seen]);
        if ($update->rowCount() !== 1) {
            throw new RuntimeException('stock');
        }
        $pdo->prepare('INSERT INTO magasin_mouvement (id_article, nature, quantite, beneficiaire) VALUES (?, ?, ?, ?)')
            ->execute([$id, (string) $input['nature'], (int) $input['quantite'], trim((string) ($input['beneficiaire'] ?? ''))]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['quantite' => 'Le mouvement n’a pas pu être enregistré.'];
    }
    return [];
}

function cdc_store_guard(string $name): void
{
    $key = (int) sprintf('%u', crc32($name));
    db()->query('SELECT pg_advisory_xact_lock(' . $key . ')');
}

/** @param array<string, mixed> $input */
function cdc_store_equipment(array $input): array
{
    $name = trim((string) ($input['nom'] ?? ''));
    $place = trim((string) ($input['lieu'] ?? ''));
    if (mb_strlen($name) < 2 || mb_strlen($place) < 2) {
        return ['nom' => 'Indiquez l’équipement et son lieu.'];
    }
    db()->prepare('INSERT INTO laboratoire_equipement (nom, lieu, situation) VALUES (?, ?, ?)')
        ->execute([$name, $place, 'Disponible']);
    return [];
}

/** @param array<string, mixed> $input */
function cdc_store_reservation(array $input): array
{
    $id = (int) ($input['id_equipement'] ?? 0);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        cdc_store_guard('laboratoire-equipement-' . $id);
        $equipment = $pdo->prepare('SELECT id_equipement FROM laboratoire_equipement WHERE id_equipement = ?');
        $equipment->execute([$id]);
        if (!$equipment->fetch()) {
            $pdo->rollBack();
            return ['id_equipement' => 'Choisissez un équipement.'];
        }
        $existing = $pdo->prepare('SELECT debut, fin FROM laboratoire_reservation WHERE id_equipement = ?');
        $existing->execute([$id]);
        $rows = [];
        foreach ($existing->fetchAll() ?: [] as $row) {
            $rows[] = [
                'debut' => date('Y-m-d H:i', strtotime((string) $row['debut'])),
                'fin' => date('Y-m-d H:i', strtotime((string) $row['fin'])),
            ];
        }
        $reservation = ['debut' => cdc_store_moment((string) ($input['debut'] ?? '')), 'fin' => cdc_store_moment((string) ($input['fin'] ?? ''))];
        $errors = cdc_reservation_errors($reservation, $rows);
        if ($errors !== []) {
            $pdo->rollBack();
            return $errors;
        }
        $pdo->prepare('INSERT INTO laboratoire_reservation (id_equipement, debut, fin, motif) VALUES (?, ?, ?, ?)')
            ->execute([$id, $reservation['debut'], $reservation['fin'], trim((string) ($input['motif'] ?? 'Réservation'))]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['debut' => 'La réservation n’a pas pu être enregistrée.'];
    }
    return [];
}

/** @param array<string, mixed> $input */
function cdc_store_intervention(array $input): array
{
    $errors = cdc_intervention_errors($input);
    $place = trim((string) ($input['lieu'] ?? ''));
    $request = trim((string) ($input['demande'] ?? ''));
    if (mb_strlen($place) < 2) {
        $errors['lieu'] = 'Indiquez le lieu.';
    }
    if (mb_strlen($request) < 2) {
        $errors['demande'] = 'Décrivez la demande.';
    }
    if ($errors !== []) {
        return $errors;
    }
    db()->prepare('INSERT INTO maintenance_intervention (lieu, domaine, demande, situation, rapport) VALUES (?, ?, ?, ?, ?)')
        ->execute([$place, (string) ($input['domaine'] ?? 'Bâtiment'), $request, (string) ($input['situation'] ?? 'Signalée'), trim((string) ($input['rapport'] ?? ''))]);
    return [];
}

/** @param array<string, mixed> $input */
function cdc_store_document(array $input): array
{
    $title = trim((string) ($input['titre'] ?? ''));
    if (mb_strlen($title) < 2) {
        return ['titre' => 'Indiquez le titre.'];
    }
    db()->prepare('INSERT INTO bibliotheque_document (titre, auteur, type_document, situation) VALUES (?, ?, ?, ?)')
        ->execute([$title, trim((string) ($input['auteur'] ?? '')), (string) ($input['type_document'] ?? 'Ouvrage'), 'Disponible']);
    return [];
}

/** @param array<string, mixed> $input */
function cdc_store_loan(array $input): array
{
    $id = (int) ($input['id_document'] ?? 0);
    $document = db()->prepare('SELECT situation FROM bibliotheque_document WHERE id_document = ?');
    $document->execute([$id]);
    $row = $document->fetch();
    if (!$row) {
        return ['document' => 'Choisissez un document.'];
    }
    $errors = cdc_loan_errors((string) $row['situation'], (string) ($input['lecteur'] ?? ''));
    if ($errors !== []) {
        return $errors;
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $update = $pdo->prepare("UPDATE bibliotheque_document SET situation = 'Emprunté' WHERE id_document = ? AND situation = 'Disponible'");
        $update->execute([$id]);
        if ($update->rowCount() !== 1) {
            throw new RuntimeException('document');
        }
        $pdo->prepare('INSERT INTO bibliotheque_pret (id_document, lecteur, date_pret) VALUES (?, ?, CURRENT_DATE)')
            ->execute([$id, trim((string) $input['lecteur'])]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['document' => 'Le prêt n’a pas pu être enregistré.'];
    }
    return [];
}

/** @param array<string, mixed> $input */
function cdc_store_return(array $input): array
{
    $id = (int) ($input['id_document'] ?? 0);
    $document = db()->prepare('SELECT situation FROM bibliotheque_document WHERE id_document = ?');
    $document->execute([$id]);
    $row = $document->fetch();
    if (!$row) {
        return ['document' => 'Choisissez un document.'];
    }
    $errors = cdc_return_errors((string) $row['situation']);
    if ($errors !== []) {
        return $errors;
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        cdc_store_guard('bibliotheque-document-' . $id);
        $close = $pdo->prepare('UPDATE bibliotheque_pret SET date_retour = CURRENT_DATE WHERE id_document = ? AND date_retour IS NULL');
        $close->execute([$id]);
        if ($close->rowCount() < 1) {
            throw new RuntimeException('pret');
        }
        $open = $pdo->prepare("UPDATE bibliotheque_document SET situation = 'Disponible' WHERE id_document = ? AND situation = 'Emprunté'");
        $open->execute([$id]);
        if ($open->rowCount() !== 1) {
            throw new RuntimeException('document');
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['document' => 'Le retour n’a pas pu être enregistré.'];
    }
    return [];
}

/** @param array<string, mixed> $input */
function cdc_store_incident(array $input): array
{
    $errors = cdc_incident_errors($input);
    $subject = trim((string) ($input['sujet'] ?? ''));
    if (mb_strlen($subject) < 2) {
        $errors['sujet'] = 'Indiquez le sujet.';
    }
    if ($errors !== []) {
        return $errors;
    }
    db()->prepare('INSERT INTO informatique_incident (sujet, systeme, nature, situation, resolution) VALUES (?, ?, ?, ?, ?)')
        ->execute([$subject, trim((string) ($input['systeme'] ?? '')), (string) ($input['nature'] ?? 'Incident'), (string) ($input['situation'] ?? 'Ouvert'), trim((string) ($input['resolution'] ?? ''))]);
    return [];
}

/** @param array<string, mixed> $input */
function cdc_store_quality(array $input): array
{
    $errors = cdc_quality_errors($input);
    if ($errors !== []) {
        return $errors;
    }
    db()->prepare('INSERT INTO qualite_action (sujet, domaine, nature, echeance, situation) VALUES (?, ?, ?, ?, ?)')
        ->execute([
            trim((string) $input['sujet']),
            trim((string) ($input['domaine'] ?? '')),
            (string) ($input['nature'] ?? 'Action d’amélioration'),
            (string) $input['echeance'],
            (string) $input['situation'],
        ]);
    return [];
}

/** @param array<string, mixed> $input */
function cdc_store_decision(array $input): array
{
    $id = (int) ($input['id_decision'] ?? 0);
    $already = false;
    if ($id > 0) {
        $current = db()->prepare('SELECT situation FROM direction_decision WHERE id_decision = ?');
        $current->execute([$id]);
        $already = (string) ($current->fetchColumn() ?: '') === 'Validée';
    }
    $errors = cdc_decision_errors($input, $already);
    if ($errors !== []) {
        return $errors;
    }
    if ($id > 0) {
        db()->prepare('UPDATE direction_decision SET sujet = ?, portee = ?, nature = ?, situation = ?, suite = ? WHERE id_decision = ?')
            ->execute([
                trim((string) $input['sujet']),
                trim((string) ($input['portee'] ?? '')),
                (string) ($input['nature'] ?? 'Décision'),
                (string) ($input['situation'] ?? 'À examiner'),
                trim((string) ($input['suite'] ?? '')),
                $id,
            ]);
        return [];
    }
    db()->prepare('INSERT INTO direction_decision (sujet, portee, nature, situation, suite) VALUES (?, ?, ?, ?, ?)')
        ->execute([
            trim((string) $input['sujet']),
            trim((string) ($input['portee'] ?? '')),
            (string) ($input['nature'] ?? 'Décision'),
            (string) ($input['situation'] ?? 'À examiner'),
            trim((string) ($input['suite'] ?? '')),
        ]);
    return [];
}

/** @param array<string, mixed> $input */
function cdc_store_graduate(array $input): array
{
    $known = db()->query('SELECT email FROM diplome_ancien')->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $errors = cdc_graduate_errors($input, array_map('strval', $known));
    if ($errors !== []) {
        return $errors;
    }
    db()->prepare('INSERT INTO diplome_ancien (nom, promotion, interet, email, situation) VALUES (?, ?, ?, ?, ?)')
        ->execute([
            trim((string) $input['nom']),
            trim((string) $input['promotion']),
            (string) ($input['interet'] ?? 'Annuaire'),
            strtolower(trim((string) $input['email'])),
            'Inscrit volontairement',
        ]);
    return [];
}

/** @param array<string, mixed> $input */
function cdc_store_contract(array $input): array
{
    $id = (int) ($input['id_membre'] ?? 0);
    $member = db()->prepare('SELECT id_membre FROM personnel_membre WHERE id_membre = ?');
    $member->execute([$id]);
    if (!$member->fetch()) {
        return ['id_membre' => 'Choisissez une personne déjà enregistrée.'];
    }
    $existing = db()->prepare('SELECT date_debut, date_fin FROM personnel_contrat WHERE id_membre = ?');
    $existing->execute([$id]);
    $rows = [];
    foreach ($existing->fetchAll() ?: [] as $row) {
        $rows[] = ['date_debut' => substr((string) $row['date_debut'], 0, 10), 'date_fin' => substr((string) $row['date_fin'], 0, 10)];
    }
    $contract = [
        'date_debut' => (string) ($input['date_debut'] ?? ''),
        'date_fin' => (string) ($input['date_fin'] ?? ''),
        'nature' => (string) ($input['nature'] ?? ''),
    ];
    $errors = cdc_contract_errors($contract, $rows);
    if ($errors !== []) {
        return $errors;
    }
    db()->prepare('INSERT INTO personnel_contrat (id_membre, nature, date_debut, date_fin) VALUES (?, ?, ?, ?)')
        ->execute([$id, $contract['nature'], $contract['date_debut'], $contract['date_fin']]);
    return [];
}

/** @param array<string, mixed> $input */
function cdc_store_pay(array $input): array
{
    $id = (int) ($input['id_membre'] ?? 0);
    $member = db()->prepare('SELECT id_membre FROM personnel_membre WHERE id_membre = ?');
    $member->execute([$id]);
    if (!$member->fetch()) {
        return ['id_membre' => 'Choisissez une personne déjà enregistrée.'];
    }
    $errors = cdc_pay_element_errors($input);
    if ($errors !== []) {
        return $errors;
    }
    $amount = str_replace(',', '.', trim((string) $input['montant']));
    db()->prepare('INSERT INTO personnel_remuneration (id_membre, libelle, periode, montant) VALUES (?, ?, ?, ?)')
        ->execute([$id, trim((string) $input['libelle']), trim((string) $input['periode']), $amount]);
    return [];
}

/** @param array<string, mixed> $input */
function cdc_store_inventory(array $input): array
{
    $id = (int) ($input['id_article'] ?? 0);
    $article = db()->prepare('SELECT quantite FROM magasin_article WHERE id_article = ?');
    $article->execute([$id]);
    $row = $article->fetch();
    if (!$row) {
        return ['id_article' => 'Choisissez un article.'];
    }
    $result = cdc_inventory_gap((int) $row['quantite'], (int) ($input['quantite_comptee'] ?? -1), (string) ($input['motif'] ?? ''));
    if ($result['errors'] !== []) {
        return $result['errors'];
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO magasin_inventaire (id_article, quantite_systeme, quantite_comptee, ecart, motif) VALUES (?, ?, ?, ?, ?)')
            ->execute([$id, (int) $row['quantite'], (int) $input['quantite_comptee'], $result['gap'], trim((string) ($input['motif'] ?? ''))]);
        $pdo->prepare('UPDATE magasin_article SET quantite = ? WHERE id_article = ?')->execute([(int) $input['quantite_comptee'], $id]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['compte' => 'L’inventaire n’a pas pu être enregistré.'];
    }
    return [];
}

/** @param array<string, mixed> $input */
function cdc_store_hold(array $input): array
{
    $id = (int) ($input['id_document'] ?? 0);
    $document = db()->prepare('SELECT situation FROM bibliotheque_document WHERE id_document = ?');
    $document->execute([$id]);
    $row = $document->fetch();
    if (!$row) {
        return ['document' => 'Choisissez un document.'];
    }
    $errors = cdc_library_hold_errors((string) $row['situation'], (string) ($input['lecteur'] ?? ''));
    if ($errors !== []) {
        return $errors;
    }
    db()->prepare('INSERT INTO bibliotheque_reservation (id_document, lecteur) VALUES (?, ?)')
        ->execute([$id, trim((string) $input['lecteur'])]);
    return [];
}

/** @param array<string, mixed> $input */
function cdc_store_licence(array $input): array
{
    $errors = cdc_licence_errors($input);
    if ($errors !== []) {
        return $errors;
    }
    db()->prepare('INSERT INTO bibliotheque_licence (titre, debut, fin) VALUES (?, ?, ?)')
        ->execute([trim((string) $input['titre']), (string) $input['debut'], (string) $input['fin']]);
    return [];
}

/** @param array<string, mixed> $input */
function cdc_store_accreditation(array $input): array
{
    $piece = [
        'reference' => (string) ($input['reference_critere'] ?? ''),
        'situation' => (string) ($input['situation'] ?? ''),
    ];
    $errors = cdc_accreditation_errors($piece);
    if (mb_strlen(trim((string) ($input['intitule'] ?? ''))) < 2) {
        $errors['intitule'] = 'Indiquez l’intitulé du critère.';
    }
    if ($errors !== []) {
        return $errors;
    }
    db()->prepare('INSERT INTO qualite_dossier (reference_critere, intitule, situation) VALUES (?, ?, ?)')
        ->execute([trim($piece['reference']), trim((string) $input['intitule']), $piece['situation']]);
    return [];
}

function cdc_store_direction_summary(): string
{
    cdc_store_ensure();
    return cdc_direction_report([
        'personnel' => (int) db()->query('SELECT COUNT(*) FROM personnel_membre')->fetchColumn(),
        'ecritures' => (int) db()->query('SELECT COUNT(*) FROM comptabilite_ecriture')->fetchColumn(),
        'articles' => (int) db()->query('SELECT COUNT(*) FROM magasin_article')->fetchColumn(),
        'documents' => (int) db()->query('SELECT COUNT(*) FROM bibliotheque_document')->fetchColumn(),
        'decisions' => (int) db()->query('SELECT COUNT(*) FROM direction_decision')->fetchColumn(),
        'examens' => (int) db()->query('SELECT COUNT(*) FROM examen_session')->fetchColumn(),
    ]);
}

/** @param array<string, mixed> $input */
function cdc_store_exam(array $input): array
{
    cdc_store_ensure();
    $exam = [
        'salle' => (string) ($input['salle'] ?? ''),
        'debut' => cdc_store_moment((string) ($input['debut'] ?? '')),
        'fin' => cdc_store_moment((string) ($input['fin'] ?? '')),
    ];
    $pdo = db();
    $pdo->beginTransaction();
    try {
        cdc_store_guard('examen-session');
        $existing = [];
        foreach ($pdo->query('SELECT salle, debut, fin FROM examen_session')->fetchAll() ?: [] as $row) {
            $existing[] = [
                'salle' => (string) $row['salle'],
                'debut' => date('Y-m-d H:i', strtotime((string) $row['debut'])),
                'fin' => date('Y-m-d H:i', strtotime((string) $row['fin'])),
            ];
        }
        $errors = cdc_exam_overlap($exam, $existing);
        if (mb_strlen(trim((string) ($input['matiere'] ?? ''))) < 2) {
            $errors['matiere'] = 'Indiquez la matière.';
        }
        if ($errors !== []) {
            $pdo->rollBack();
            return $errors;
        }
        $pdo->prepare("INSERT INTO examen_session (matiere, salle, debut, fin, statut) VALUES (?, ?, ?, ?, 'Ouverte')")
            ->execute([trim((string) $input['matiere']), trim($exam['salle']), $exam['debut'], $exam['fin']]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['salle' => 'La session n’a pas pu être enregistrée.'];
    }
    return [];
}

function cdc_store_exam_lock(int $id): array
{
    cdc_store_ensure();
    $query = db()->prepare('SELECT id_session, statut FROM examen_session WHERE id_session = ?');
    $query->execute([$id]);
    $row = $query->fetch();
    if (!$row) {
        return ['session' => 'Cette session est introuvable.'];
    }
    if (cdc_exam_locked($row)) {
        return ['statut' => 'Cette session est déjà verrouillée.'];
    }
    db()->prepare("UPDATE examen_session SET statut = 'Verrouillée' WHERE id_session = ?")->execute([$id]);
    return [];
}

function cdc_store_exams(): array
{
    cdc_store_ensure();
    return db()->query('SELECT id_session, matiere, salle, debut, fin, statut FROM examen_session ORDER BY debut DESC LIMIT 40')->fetchAll() ?: [];
}
