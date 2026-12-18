<?php
declare(strict_types=1);

require_once __DIR__ . '/cdc_operations.php';

function mission_service(): string
{
    $allowed = ['direction-pedagogique', 'partenaires-de-stage'];
    if (function_exists('is_admin') && is_admin()) {
        $slug = (string) ($_GET['service'] ?? $_POST['service'] ?? 'direction-pedagogique');
        return in_array($slug, $allowed, true) ? $slug : '';
    }
    if (!function_exists('is_service') || !is_service() || current_service_id() < 1) {
        return '';
    }
    $slug = current_service_slug();
    return in_array($slug, $allowed, true) ? $slug : '';
}

function mission_actor_id(): int
{
    return (function_exists('is_admin') && is_admin())
        ? (int) ($_SESSION['admin_id'] ?? 0)
        : current_service_id();
}

function mission_reviewer(): bool
{
    if (function_exists('is_admin') && is_admin()) {
        return true;
    }
    return is_stage() && current_stage_id() > 0 && role_can('stage.review');
}

function mission_text(array $data, string $key, int $max = 100): string
{
    $value = is_string($data[$key] ?? null) ? trim($data[$key]) : '';
    if ($value === '' || mb_strlen($value) > $max) {
        throw new InvalidArgumentException("Champ obligatoire ou trop long : $key.");
    }
    return $value;
}

function mission_date(array $data, string $key): string
{
    $date = mission_text($data, $key, 10);
    if (!cdc_date_ok($date) || $date < '1900-01-01') {
        throw new InvalidArgumentException('Indiquez une date valide.');
    }
    return $date;
}

function mission_count(array $data, string $key): int
{
    $count = filter_var($data[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 9999]]);
    if (!$count) {
        throw new InvalidArgumentException("Indiquez un nombre entre 1 et 9 999 : $key.");
    }
    return $count;
}

function mission_capacity_schema(PDO $pdo): void
{
    // stage_proposition and stage_capacite already belong to student placements.
    $pdo->exec("CREATE TABLE IF NOT EXISTS mission_partenaire_capacite (
        reference VARCHAR(32) PRIMARY KEY, partenaire INTEGER NOT NULL,
        unite VARCHAR(100) NOT NULL, specialite VARCHAR(100) NOT NULL,
        niveau VARCHAR(100) NOT NULL, type_stage VARCHAR(100) NOT NULL,
        debut DATE NOT NULL, fin DATE NOT NULL, places INTEGER NOT NULL,
        creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        statut VARCHAR(20) NOT NULL DEFAULT 'En attente',
        confirmees INTEGER, reponse VARCHAR(300), agent INTEGER, decision TIMESTAMP,
        UNIQUE (partenaire, unite, specialite, niveau, type_stage, debut, fin)
    )");
}

function mission_propose(PDO $pdo, array $data): void
{
    if (mission_service() !== 'partenaires-de-stage') {
        throw new DomainException();
    }
    $start = mission_date($data, 'debut');
    $end = mission_date($data, 'fin');
    if ($start > $end) {
        throw new InvalidArgumentException('La fin doit suivre le début de la période.');
    }
    $query = $pdo->prepare('INSERT INTO mission_partenaire_capacite
        (reference, partenaire, unite, specialite, niveau, type_stage, debut, fin, places)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON CONFLICT (partenaire, unite, specialite, niveau, type_stage, debut, fin) DO NOTHING');
    $query->execute([bin2hex(random_bytes(16)), mission_actor_id(), mission_text($data, 'unite'),
        mission_text($data, 'specialite'), mission_text($data, 'niveau'), mission_text($data, 'type_stage'),
        $start, $end, mission_count($data, 'places')]);
    if (!$query->rowCount()) {
        throw new InvalidArgumentException('Vous avez déjà transmis une proposition pour cette unité, ce public et cette période.');
    }
}

function mission_capacities(PDO $pdo): array
{
    if (mission_service() === 'partenaires-de-stage') {
        $query = $pdo->prepare('SELECT unite, specialite, niveau, type_stage, debut, fin, places,
            statut, confirmees, reponse, decision, creation FROM mission_partenaire_capacite
            WHERE partenaire = ? ORDER BY creation DESC');
        $query->execute([mission_actor_id()]);
        return $query->fetchAll();
    }
    if (!mission_reviewer()) {
        throw new DomainException();
    }
    return $pdo->query("SELECT p.*, u.nom FROM mission_partenaire_capacite p
        LEFT JOIN service_user u ON u.id_service = p.partenaire AND u.service_slug = 'partenaires-de-stage'
        ORDER BY CASE WHEN p.decision IS NULL THEN 0 ELSE 1 END, p.debut, p.creation")->fetchAll();
}

function mission_review(PDO $pdo, array $data): void
{
    if (!mission_reviewer()) {
        throw new DomainException();
    }
    $status = match ($data['decision'] ?? '') {
        'confirmer' => 'Confirmée',
        'refuser' => 'Refusée',
        default => throw new InvalidArgumentException('Décision inconnue.'),
    };
    $places = $status === 'Confirmée' ? mission_count($data, 'confirmees') : 0;
    $query = $pdo->prepare("UPDATE mission_partenaire_capacite SET statut = ?, confirmees = ?, reponse = ?,
        agent = ?, decision = CURRENT_TIMESTAMP WHERE reference = ? AND decision IS NULL AND places >= ?");
    $reviewer = current_stage_id() > 0 ? current_stage_id() : mission_actor_id();
    $query->execute([$status, $places, mission_text($data, 'reponse', 300), $reviewer,
        mission_text($data, 'reference', 32), $places]);
    if (!$query->rowCount()) {
        throw new InvalidArgumentException('Proposition introuvable, déjà traitée ou capacité dépassée.');
    }
}

function mission_teaching(PDO $pdo): array
{
    if (mission_service() !== 'direction-pedagogique') {
        throw new DomainException();
    }
    // Published timetable slots are recurring plans, not proof of attendance.
    return $pdo->query('SELECT g.semestre, t.semaine, COUNT(*) AS seances,
        COUNT(DISTINCT t.id_mat) AS matieres, COUNT(DISTINCT t.id_groupe) AS groupes,
        COUNT(DISTINCT en.id_enseignant) AS enseignants,
        SUM(CASE WHEN en.id_enseignant IS NULL THEN 1 ELSE 0 END) AS sans_enseignant
        FROM emploi_temps t JOIN groupe g ON g.id_groupe = t.id_groupe
        LEFT JOIN enseignant en ON en.id_enseignant = t.id_enseignant
        GROUP BY g.semestre, t.semaine ORDER BY g.semestre, t.semaine')->fetchAll();
}

function mission_followups(PDO $pdo, ?array $data): array
{
    if (mission_service() !== 'direction-pedagogique') {
        throw new DomainException();
    }
    $pdo->exec('CREATE TABLE IF NOT EXISTS pedagogie_suivi (
        reference VARCHAR(32) PRIMARY KEY, auteur INTEGER NOT NULL, public_cible VARCHAR(100) NOT NULL,
        mesure VARCHAR(300) NOT NULL, echeance DATE NOT NULL, creation TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        bilan VARCHAR(300), cloture TIMESTAMP
    )');
    $owner = mission_actor_id();
    if ($data !== null) {
        if (($data['action'] ?? '') === 'planifier') {
            $pdo->prepare('INSERT INTO pedagogie_suivi (reference, auteur, public_cible, mesure, echeance)
                VALUES (?, ?, ?, ?, ?)')->execute([bin2hex(random_bytes(16)), $owner, mission_text($data, 'public_cible'),
                    mission_text($data, 'mesure', 300), mission_date($data, 'echeance')]);
        } elseif (($data['action'] ?? '') === 'clore') {
            $query = $pdo->prepare('UPDATE pedagogie_suivi SET bilan = ?, cloture = CURRENT_TIMESTAMP
                WHERE reference = ? AND auteur = ? AND cloture IS NULL');
            $query->execute([mission_text($data, 'bilan', 300), mission_text($data, 'reference', 32), $owner]);
            if (!$query->rowCount()) {
                throw new InvalidArgumentException('Action introuvable ou déjà clôturée.');
            }
        } else {
            throw new InvalidArgumentException('Action inconnue.');
        }
    }
    $query = $pdo->prepare('SELECT reference, public_cible, mesure, echeance, bilan, cloture
        FROM pedagogie_suivi WHERE auteur = ? ORDER BY CASE WHEN cloture IS NULL THEN 0 ELSE 1 END, echeance');
    $query->execute([$owner]);
    return $query->fetchAll();
}
