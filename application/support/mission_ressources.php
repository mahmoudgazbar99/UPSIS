<?php
declare(strict_types=1);

const MR_LIBRARY = 'bibliotheque-et-ressources-numeriques';
const MR_SUPPORT = 'informatique-et-systemes-dinformation';
const MR_READER = 'personnel';
const MR_PRIORITY = ['Normale', 'Faible', 'Élevée', 'Critique'];
const MR_CATEGORIES = ['Accès au compte', 'Portail institutionnel', 'Connexion', 'Messagerie', 'Logiciel', 'Matériel', 'Impression', 'Formation', 'Autre'];
const MR_TYPES = ['Ouvrage', 'Revue', 'Ressource numérique'];
const MR_ACTIONS = [
    'reserve' => 'Préparer pour le retrait', 'lend' => 'Enregistrer le prêt', 'return' => 'Enregistrer le retour',
    'cancel' => 'Annuler', 'reject' => 'Refuser', 'claim' => 'Me saisir de la demande',
    'resolve' => 'Communiquer la solution', 'confirm' => 'Confirmer la résolution', 'reopen' => 'Signaler que le problème persiste',
    'answer' => 'Répondre et clôturer',
];

function mr_access(string $slug, int $id): bool
{
    return $id > 0 && in_array($slug, [MR_READER, MR_LIBRARY, MR_SUPPORT], true);
}

function mr_schema(PDO $db): void
{
    $key = match ($db->getAttribute(PDO::ATTR_DRIVER_NAME)) {
        'sqlite' => 'INTEGER PRIMARY KEY',
        'mysql' => 'BIGINT AUTO_INCREMENT PRIMARY KEY',
        default => 'BIGSERIAL PRIMARY KEY',
    };
    $db->exec("CREATE TABLE IF NOT EXISTS mission_ressource (
        id_demande $key, demandeur BIGINT NOT NULL, bureau VARCHAR(80) NOT NULL,
        categorie VARCHAR(60) NOT NULL, sujet VARCHAR(180) NOT NULL, description TEXT NOT NULL,
        priorite VARCHAR(20) NOT NULL, statut VARCHAR(40) NOT NULL, agent BIGINT,
        id_document BIGINT, id_pret BIGINT, echeance DATE, revision INTEGER NOT NULL DEFAULT 0,
        creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $db->exec("CREATE TABLE IF NOT EXISTS mission_ressource_suivi (
        id_demande BIGINT NOT NULL, revision INTEGER NOT NULL, acteur BIGINT NOT NULL,
        statut VARCHAR(40) NOT NULL, message TEXT NOT NULL, creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id_demande, revision)
    )");
}

function mr_query(PDO $db, string $sql, array $args): PDOStatement
{
    $stmt = $db->prepare($sql);
    $stmt->execute($args);
    return $stmt;
}

function mr_catalogue(PDO $db, string $query, string $type, bool $available, int $offset): array
{
    $sql = "SELECT id_document, titre, auteur, type_document, situation FROM bibliotheque_document
        WHERE type_document IN (?, ?, ?) AND situation IN ('Disponible', 'Emprunté', 'Réservé')
        AND (LOWER(titre) LIKE LOWER(?) ESCAPE '!' OR LOWER(auteur) LIKE LOWER(?) ESCAPE '!')";
    $term = '%' . strtr(trim($query), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    $args = [...MR_TYPES, $term, $term];
    if ($type !== '') {
        $sql .= ' AND type_document = ?';
        $args[] = $type;
    }
    if ($available) {
        $sql .= " AND situation = 'Disponible'";
    }
    return mr_query($db, $sql . ' ORDER BY titre, id_document LIMIT 21 OFFSET ' . max(0, $offset), $args)->fetchAll(PDO::FETCH_ASSOC);
}

function mr_scope(string $slug, int $id): array
{
    if (!mr_access($slug, $id)) {
        throw new DomainException('Accès refusé.');
    }
    return $slug === MR_READER ? ['m.demandeur = ?', $id] : ['m.bureau = ?', $slug];
}

function mr_requests(PDO $db, string $slug, int $id, int $offset = 0, ?int $target = null): array
{
    [$scope, $value] = mr_scope($slug, $id);
    $sql = "SELECT m.*, p.date_retour, p.date_pret, u.nom AS demandeur_nom
        FROM mission_ressource m LEFT JOIN bibliotheque_pret p ON p.id_pret = m.id_pret
        LEFT JOIN service_user u ON u.id_service = m.demandeur WHERE $scope";
    $args = [$value];
    if ($target !== null) {
        $sql .= ' AND m.id_demande = ?';
        $args[] = $target;
    }
    $sql .= " ORDER BY CASE WHEN m.statut IN ('Retour enregistré','Clôturée','Refusée','Annulée')
        OR p.date_retour IS NOT NULL THEN 1 ELSE 0 END, m.id_demande DESC LIMIT 21 OFFSET " . max(0, $offset);
    $rows = mr_query($db, $sql, $args)->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$row) {
        // Le guichet historique peut lui aussi enregistrer la restitution.
        if ($row['date_retour'] !== null) {
            $row['statut'] = 'Retour enregistré';
        }
    }
    return $rows;
}

function mr_history(PDO $db, string $slug, int $id, array $targets): array
{
    [$scope, $value] = mr_scope($slug, $id);
    if (!$targets) {
        return [];
    }
    $slots = implode(',', array_fill(0, count($targets), '?'));
    return mr_query($db, "SELECT s.id_demande, s.creation, s.statut, s.message FROM mission_ressource_suivi s
        JOIN mission_ressource m ON m.id_demande = s.id_demande WHERE $scope AND m.id_demande IN ($slots)
        ORDER BY s.revision", [$value, ...$targets])->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_ASSOC);
}

function mr_text(array $input, string $key, int $limit, int $min = 1): string
{
    $value = is_string($input[$key] ?? null) ? trim($input[$key]) : '';
    if (mb_strlen($value) < $min || mb_strlen($value) > $limit || str_contains($value, "\0")) {
        throw new DomainException("Vérifiez le champ « $key » ($min à $limit caractères).");
    }
    return $value;
}

function mr_create(PDO $db, int $id, array $input): void
{
    $category = mr_text($input, 'categorie', 60);
    $priority = mr_text($input, 'priorite', 20);
    $description = mr_text($input, 'description', 2000, 3);
    $document = null;
    $desk = MR_LIBRARY;
    if (!in_array($priority, MR_PRIORITY, true)) {
        throw new DomainException('Priorité invalide.');
    }
    if (in_array($category, ['Prêt', 'Réservation', 'Accès documentaire'], true)) {
        $document = filter_var($input['document'] ?? null, FILTER_VALIDATE_INT);
        $row = mr_query($db, 'SELECT titre, type_document, situation FROM bibliotheque_document WHERE id_document = ?', [(int) $document])->fetch(PDO::FETCH_ASSOC);
        if (!$row || !in_array($row['type_document'], MR_TYPES, true)
            || !in_array($row['situation'], ['Disponible', 'Emprunté', 'Réservé'], true)
            || ($category !== 'Accès documentaire' && $row['type_document'] === 'Ressource numérique')
            || ($category === 'Prêt' && $row['situation'] !== 'Disponible')) {
            throw new DomainException('Document indisponible pour cette opération.');
        }
        $subject = $row['titre'];
    } else {
        $subject = mr_text($input, 'sujet', 180, 2);
        if (in_array($category, MR_CATEGORIES, true)) {
            $desk = MR_SUPPORT;
        } elseif (!in_array($category, ['Suggestion d’acquisition', 'Recherche documentaire'], true)) {
            throw new DomainException('Catégorie inconnue.');
        }
    }
    mr_query($db, "INSERT INTO mission_ressource (demandeur, bureau, categorie, sujet, description, priorite, id_document, statut)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'Soumise')", [$id, $desk, $category, $subject, $description, $priority, $document]);
}

function mr_actions(array $row, string $slug, int $id): array
{
    if (!mr_access($slug, $id)) {
        return [];
    }
    if ($slug === MR_READER) {
        if ((int) $row['demandeur'] !== $id) {
            return [];
        }
        return match ($row['statut']) {
            'Soumise', 'À retirer' => ['cancel'],
            'Résolue' => ['confirm', 'reopen'],
            default => [],
        };
    }
    if ($row['bureau'] !== $slug) {
        return [];
    }
    if ($slug === MR_SUPPORT) {
        return match ($row['statut']) {
            'Soumise' => ['claim', 'reject'],
            'En traitement' => (int) $row['agent'] === $id ? ['resolve', 'reject'] : [],
            default => [],
        };
    }
    return match ($row['statut']) {
        'Soumise' => in_array($row['categorie'], ['Prêt', 'Réservation'], true)
            ? ['reserve', 'lend', 'reject'] : ['answer', 'reject'],
        'À retirer' => ['lend', 'cancel'],
        'En prêt' => ['return'],
        default => [],
    };
}

function mr_handle(PDO $db, string $slug, int $id, array $input): void
{
    mr_scope($slug, $id);
    $action = mr_text($input, 'action', 20);
    if ($slug === MR_READER && $action === 'create') {
        mr_create($db, $id, $input);
        return;
    }
    $target = (int) filter_var($input['demande'] ?? null, FILTER_VALIDATE_INT);
    $db->beginTransaction();
    try {
        $row = mr_requests($db, $slug, $id, 0, $target)[0] ?? null;
        if (!$row || !in_array($action, mr_actions($row, $slug, $id), true)
            || filter_var($input['revision'] ?? null, FILTER_VALIDATE_INT) !== (int) $row['revision']) {
            throw new DomainException('Opération impossible. Actualisez la liste des demandes.');
        }
        $message = mr_text($input, 'message', 1000, in_array($action, ['answer', 'resolve', 'reject', 'reopen', 'return'], true) ? 3 : 0);
        $status = match ($action) {
            'claim', 'reopen' => 'En traitement', 'resolve' => 'Résolue', 'confirm', 'answer' => 'Clôturée',
            'reject' => 'Refusée', 'cancel' => 'Annulée', 'lend' => 'En prêt', 'reserve' => 'À retirer', 'return' => 'Retour enregistré',
        };
        $agent = $slug === MR_READER ? $row['agent'] : $id;
        $due = $row['echeance'];
        $loan = $row['id_pret'];
        $held = $row['statut'] === 'À retirer';
        if ($action === 'lend') {
            $due = mr_text($input, 'echeance', 10);
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $due);
            if (!$date || $date->format('Y-m-d') !== $due || $due < date('Y-m-d')) {
                throw new DomainException('Indiquez une date de retour valide, à partir d’aujourd’hui.');
            }
        }
        if (in_array($action, ['lend', 'reserve', 'return'], true) || ($held && $action === 'cancel')) {
            $from = $action === 'return' ? 'Emprunté' : ($held ? 'Réservé' : 'Disponible');
            $to = match ($action) {
                'lend' => 'Emprunté', 'reserve' => 'Réservé', default => 'Disponible',
            };
            if (mr_query($db, 'UPDATE bibliotheque_document SET situation = ? WHERE id_document = ? AND situation = ?',
                [$to, $row['id_document'], $from])->rowCount() !== 1) {
                throw new DomainException('La disponibilité du document a changé.');
            }
            if ($action === 'lend') {
                $pg = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
                $stmt = mr_query($db, 'INSERT INTO bibliotheque_pret (id_document, lecteur, date_pret) VALUES (?, ?, CURRENT_DATE)'
                    . ($pg ? ' RETURNING id_pret' : ''), [$row['id_document'], 'Personnel n°' . $row['demandeur']]);
                $loan = $pg ? $stmt->fetchColumn() : $db->lastInsertId();
            } elseif ($action === 'return' && mr_query($db, 'UPDATE bibliotheque_pret SET date_retour = CURRENT_DATE
                WHERE id_pret = ? AND id_document = ? AND date_retour IS NULL', [$loan, $row['id_document']])->rowCount() !== 1) {
                throw new DomainException('Ce prêt n’est plus ouvert.');
            }
        }
        $changed = mr_query($db, 'UPDATE mission_ressource SET statut = ?, agent = ?, id_pret = ?, echeance = ?, revision = revision + 1
            WHERE id_demande = ? AND revision = ?', [$status, $agent, $loan, $due, $target, $row['revision']]);
        if ($changed->rowCount() !== 1) {
            throw new DomainException('Demande déjà modifiée.');
        }
        mr_query($db, 'INSERT INTO mission_ressource_suivi (id_demande, revision, acteur, statut, message) VALUES (?, ?, ?, ?, ?)',
            [$target, (int) $row['revision'] + 1, $id, $status, $message]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}
