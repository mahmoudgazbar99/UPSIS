<?php
declare(strict_types=1);

const DIPLOME_PERSONNEL = 'espace-diplome';
const DIPLOME_BUREAU = 'diplomes-et-anciens-etudiants';
const DIPLOME_RUBRIQUES = ['Offre d’emploi', 'Formation complémentaire', 'Rencontre scientifique', 'Actualité', 'Participation institutionnelle'];
const DIPLOME_SITUATIONS = ['En emploi', 'En recherche d’emploi', 'En formation', 'Autre situation'];

function mission_diplome_ensure(PDO $pdo): void
{
    // Do not import the staff register: it contains no consent for publication.
    $pdo->exec('CREATE TABLE IF NOT EXISTS diplome_profil (
        id_service INTEGER PRIMARY KEY, nom VARCHAR(120) NOT NULL, promotion INTEGER NOT NULL,
        email VARCHAR(254) NOT NULL, visible SMALLINT NOT NULL DEFAULT 0,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS diplome_enquete (
        id_service INTEGER PRIMARY KEY, situation VARCHAR(60) NOT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS diplome_annonce (
        reference_annonce VARCHAR(32) PRIMARY KEY, auteur INTEGER NOT NULL,
        rubrique VARCHAR(60) NOT NULL, titre VARCHAR(140) NOT NULL, contenu VARCHAR(2000) NOT NULL,
        publiee SMALLINT NOT NULL DEFAULT 0, responsable INTEGER,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    )');
}

function mission_diplome_text(array $input, string $key, int $max): string
{
    $value = is_string($input[$key] ?? null) ? trim($input[$key]) : '';
    if ($value === '' || mb_strlen($value) > $max) {
        throw new InvalidArgumentException('Vérifiez les champs obligatoires et leur longueur.');
    }
    return $value;
}

function mission_diplome_save(PDO $pdo, string $slug, int $id, array $input): string
{
    $staff = $slug === DIPLOME_BUREAU;
    $action = $input['action'] ?? '';
    if ($id <= 0 || (!$staff && $slug !== DIPLOME_PERSONNEL)) {
        throw new InvalidArgumentException('Accès non autorisé.');
    }
    if (!$staff && $action === 'profil') {
        $name = mission_diplome_text($input, 'nom', 120);
        $email = mission_diplome_text($input, 'email', 254);
        $year = mission_diplome_text($input, 'promotion', 4);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^\d{4}$/D', $year)
            || (int) $year < 1900 || (int) $year > (int) date('Y')) {
            throw new InvalidArgumentException('Vérifiez votre courriel et votre année de diplôme.');
        }
        $visible = ($input['visible'] ?? null) === '1';
        $pdo->prepare('INSERT INTO diplome_profil (id_service, nom, promotion, email, visible)
            VALUES (?, ?, ?, ?, ?) ON CONFLICT (id_service) DO UPDATE SET
            nom = excluded.nom, promotion = excluded.promotion, email = excluded.email,
            visible = excluded.visible, updated_at = CURRENT_TIMESTAMP')
            ->execute([$id, $name, $year, $email, (int) $visible]);
        return $visible ? 'Profil inscrit dans l’annuaire.' : 'Profil privé, hors annuaire.';
    }
    if (!$staff && $action === 'enquete') {
        $answer = mission_diplome_text($input, 'situation', 60);
        if (!in_array($answer, DIPLOME_SITUATIONS, true)) {
            throw new InvalidArgumentException('Choisissez une situation professionnelle.');
        }
        $pdo->prepare('INSERT INTO diplome_enquete (id_service, situation) VALUES (?, ?)
            ON CONFLICT (id_service) DO UPDATE SET situation = excluded.situation, updated_at = CURRENT_TIMESTAMP')
            ->execute([$id, $answer]);
        return 'Réponse enregistrée.';
    }
    if (!$staff && $action === 'retirer_reponse') {
        $pdo->prepare('DELETE FROM diplome_enquete WHERE id_service = ?')->execute([$id]);
        return 'Réponse retirée.';
    }
    if ($action === 'annonce') {
        $category = mission_diplome_text($input, 'rubrique', 60);
        if (!in_array($category, DIPLOME_RUBRIQUES, true)) {
            throw new InvalidArgumentException('Choisissez une rubrique.');
        }
        $pdo->prepare('INSERT INTO diplome_annonce
            (reference_annonce, auteur, rubrique, titre, contenu, publiee, responsable) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([bin2hex(random_bytes(16)), $id, $category, mission_diplome_text($input, 'titre', 140),
                mission_diplome_text($input, 'contenu', 2000), (int) $staff, $staff ? $id : null]);
        return $staff ? 'Annonce publiée.' : 'Proposition transmise au bureau pour validation.';
    }
    if ($staff && in_array($action, ['publier', 'retirer'], true)) {
        $ref = mission_diplome_text($input, 'reference_annonce', 32);
        if ($action === 'publier') {
            $stmt = $pdo->prepare('UPDATE diplome_annonce SET publiee = 1, responsable = ? WHERE reference_annonce = ? AND publiee = 0');
            $stmt->execute([$id, $ref]);
        } else {
            $stmt = $pdo->prepare('DELETE FROM diplome_annonce WHERE reference_annonce = ?');
            $stmt->execute([$ref]);
        }
        if (!$stmt->rowCount()) {
            throw new InvalidArgumentException('Cette annonce n’est plus disponible.');
        }
        return $action === 'publier' ? 'Annonce publiée.' : 'Annonce retirée.';
    }
    throw new InvalidArgumentException('Opération non autorisée.');
}

function mission_diplome_data(PDO $pdo, string $slug, int $id): array
{
    $staff = $slug === DIPLOME_BUREAU;
    if ($id <= 0 || (!$staff && $slug !== DIPLOME_PERSONNEL)) {
        throw new InvalidArgumentException('Accès non autorisé.');
    }
    $data = [];
    if ($staff) {
        $data['resultats'] = $pdo->query('SELECT situation, COUNT(*) AS total FROM diplome_enquete GROUP BY situation')
            ->fetchAll(PDO::FETCH_KEY_PAIR);
    } else {
        $profile = $pdo->prepare('SELECT nom, promotion, email, visible FROM diplome_profil WHERE id_service = ?');
        $profile->execute([$id]);
        $data['profil'] = $profile->fetch(PDO::FETCH_ASSOC) ?: [];
        $survey = $pdo->prepare('SELECT situation FROM diplome_enquete WHERE id_service = ?');
        $survey->execute([$id]);
        $data['reponse'] = $survey->fetchColumn() ?: '';
    }
    $data['annuaire'] = $pdo->query('SELECT nom, promotion, email FROM diplome_profil WHERE visible = 1 ORDER BY nom')
        ->fetchAll(PDO::FETCH_ASSOC);
    $data['annonces'] = $pdo->query('SELECT reference_annonce, rubrique, titre, contenu, publiee FROM diplome_annonce'
        . ($staff ? '' : ' WHERE publiee = 1') . ' ORDER BY publiee, created_at DESC')->fetchAll(PDO::FETCH_ASSOC);
    return $data;
}
