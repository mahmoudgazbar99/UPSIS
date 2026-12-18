<?php
declare(strict_types=1);

require_once __DIR__ . '/mission_academique.php';

function mission_exam_schema(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS examen_planification (
        id_session INTEGER PRIMARY KEY REFERENCES examen_session(id_session) ON DELETE CASCADE,
        formation VARCHAR(100) NOT NULL, niveau VARCHAR(100) NOT NULL, groupe VARCHAR(100) NOT NULL,
        session_label VARCHAR(100) NOT NULL, surveillant VARCHAR(100) NOT NULL,
        capacite INTEGER NOT NULL, convoques INTEGER NOT NULL
    )');
}

function mission_exam_key(string $value): string
{
    return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value)));
}

function mission_exam_save(PDO $pdo, array $data): void
{
    $subject = mission_text($data, 'matiere', 160);
    $room = mission_text($data, 'salle', 80);
    $start = str_replace('T', ' ', mission_text($data, 'debut', 16));
    $end = str_replace('T', ' ', mission_text($data, 'fin', 16));
    $errors = cdc_exam_overlap(['debut' => $start, 'fin' => $end, 'salle' => $room], []);
    if ($errors || mb_strlen($subject) < 2) {
        throw new InvalidArgumentException($errors ? reset($errors) : 'Indiquez la matière.');
    }
    $capacity = mission_count($data, 'capacite');
    $size = mission_count($data, 'convoques');
    if ($size > $capacity) {
        throw new InvalidArgumentException('Le nombre de convoqués dépasse la capacité de la salle.');
    }
    $course = mission_text($data, 'formation');
    $level = mission_text($data, 'niveau');
    $group = mission_text($data, 'groupe');
    $label = mission_text($data, 'session_label');
    $monitor = mission_text($data, 'surveillant');
    $pdo->beginTransaction();
    try {
        // Serialize with legacy exam writers on Postgres; include legacy rooms in the check.
        if (
            function_exists('cdc_store_guard')
            && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
        ) {
            cdc_store_guard('examen-session');
        }
        $query = $pdo->prepare('SELECT s.salle, p.formation, p.niveau, p.groupe, p.surveillant
            FROM examen_session s LEFT JOIN examen_planification p ON p.id_session = s.id_session
            WHERE s.debut < ? AND s.fin > ?');
        $query->execute([$end, $start]);
        foreach ($query as $other) {
            if (mission_exam_key($room) === mission_exam_key($other['salle'])) {
                throw new InvalidArgumentException('Cette salle est déjà réservée sur ce créneau.');
            }
            if (mission_exam_key($monitor) === mission_exam_key((string) $other['surveillant'])) {
                throw new InvalidArgumentException('Le surveillant est déjà affecté sur ce créneau.');
            }
            if (mission_exam_key($course) === mission_exam_key((string) $other['formation'])
                && mission_exam_key($level) === mission_exam_key((string) $other['niveau'])
                && mission_exam_key($group) === mission_exam_key((string) $other['groupe'])) {
                throw new InvalidArgumentException('Ce groupe a déjà une épreuve sur ce créneau.');
            }
        }
        $insert = $pdo->prepare("INSERT INTO examen_session (matiere, salle, debut, fin, statut)
            VALUES (?, ?, ?, ?, 'Ouverte') RETURNING id_session");
        $insert->execute([$subject, $room, $start, $end]);
        $id = $insert->fetchColumn();
        $insert->closeCursor();
        $pdo->prepare('INSERT INTO examen_planification
            (id_session, formation, niveau, groupe, session_label, surveillant, capacite, convoques)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([$id, $course, $level, $group, $label, $monitor, $capacity, $size]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}
