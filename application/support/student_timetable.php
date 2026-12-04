<?php
declare(strict_types=1);

function student_timetable_days(): array
{
    return ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];
}

/**
 * The six fallback columns mirror the institutional 08:15–13:00 and 15:00–18:00 windows.
 *
 * @return list<array{start:string,end:string}>
 */
function student_timetable_slots(): array
{
    return [
        ['start' => '08:15', 'end' => '09:45'],
        ['start' => '09:45', 'end' => '11:15'],
        ['start' => '11:15', 'end' => '13:00'],
        ['start' => '13:00', 'end' => '15:00'],
        ['start' => '15:00', 'end' => '16:30'],
        ['start' => '16:30', 'end' => '18:00'],
    ];
}

function student_timetable_ensure(PDO $pdo): void
{
    static $ready = false;
    if ($ready || app_schema_is_ready('student_timetable_v1')) {
        $ready = true;
        return;
    }

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS student_timetable (
          id_etudiant INT UNSIGNED NOT NULL,
          schema_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
          schedule_json LONGTEXT NOT NULL,
          updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id_etudiant)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    app_schema_mark_ready('student_timetable_v1');
    $ready = true;
}

function student_timetable_empty(): array
{
    return [
        'schemaVersion' => 1,
        'className' => '',
        'groups' => [],
        'subjects' => [],
        'ignoredImports' => [],
        'sessions' => [],
    ];
}

function student_timetable_get(PDO $pdo, int $studentId): ?array
{
    student_timetable_ensure($pdo);
    $query = $pdo->prepare(
        'SELECT schedule_json FROM student_timetable WHERE id_etudiant = ? LIMIT 1'
    );
    $query->execute([$studentId]);
    $row = $query->fetch();
    if (!$row) {
        return null;
    }

    $decoded = json_decode((string) $row['schedule_json'], true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Les données de votre emploi du temps sont illisibles.');
    }

    return student_timetable_validate_data($decoded);
}

function student_timetable_text(mixed $value, int $maxLength): string
{
    if (!is_scalar($value)) {
        return '';
    }
    return mb_substr(trim((string) $value), 0, $maxLength);
}

function student_timetable_time_valid(string $time): bool
{
    if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time) !== 1) {
        return false;
    }
    return true;
}

function student_timetable_time_minutes(string $time): int
{
    [$hour, $minute] = array_map('intval', explode(':', $time));
    return ($hour * 60) + $minute;
}

function student_timetable_slot_for_time(string $time): int
{
    $minute = student_timetable_time_minutes($time);
    foreach (student_timetable_slots() as $index => $slot) {
        if ($minute >= student_timetable_time_minutes($slot['start'])
            && $minute < student_timetable_time_minutes($slot['end'])) {
            return $index;
        }
    }

    $nearest = 0;
    $distance = PHP_INT_MAX;
    foreach (student_timetable_slots() as $index => $slot) {
        $start = student_timetable_time_minutes($slot['start']);
        $end = student_timetable_time_minutes($slot['end']);
        $nextDistance = min(abs($minute - $start), abs($minute - $end));
        if ($nextDistance < $distance) {
            $nearest = $index;
            $distance = $nextDistance;
        }
    }
    return $nearest;
}

function student_timetable_import_slots(string $start, string $end): array
{
    $slots = student_timetable_slots();
    $startMinute = student_timetable_time_minutes($start);
    $endMinute = student_timetable_time_minutes($end);
    $first = null;
    $last = null;
    foreach ($slots as $index => $slot) {
        $slotStart = student_timetable_time_minutes($slot['start']);
        $slotEnd = student_timetable_time_minutes($slot['end']);
        if ($startMinute < $slotEnd && $endMinute > $slotStart) {
            $first ??= $index;
            $last = $index;
        }
    }
    if ($first === null || $last === null) {
        $first = student_timetable_slot_for_time($start);
        $last = $first;
    }
    return [$first, min(count($slots), $last + 1)];
}

/**
 * Validate and migrate stored data to the current version before returning it.
 *
 * @return array{schemaVersion:int,className:string,groups:list<string>,subjects:list<array<string,string>>,sessions:list<array<string,mixed>>}
 */
function student_timetable_validate_data(array $data): array
{
    $clean = student_timetable_empty();
    $clean['className'] = student_timetable_text($data['className'] ?? '', 100);

    foreach (array_slice((array) ($data['groups'] ?? []), 0, 8) as $group) {
        $label = student_timetable_text($group, 80);
        if ($label !== '' && !in_array($label, $clean['groups'], true)) {
            $clean['groups'][] = $label;
        }
    }

    foreach (array_slice((array) ($data['subjects'] ?? []), 0, 200) as $subject) {
        if (!is_array($subject)) {
            continue;
        }
        $name = student_timetable_text($subject['name'] ?? '', 120);
        if ($name === '') {
            continue;
        }
        $clean['subjects'][] = [
            'id' => student_timetable_text($subject['id'] ?? '', 80),
            'name' => $name,
            'code' => student_timetable_text($subject['code'] ?? '', 40),
        ];
    }

    foreach (array_slice((array) ($data['ignoredImports'] ?? []), 0, 500) as $externalId) {
        $externalId = student_timetable_text($externalId, 120);
        if ($externalId !== '' && !in_array($externalId, $clean['ignoredImports'], true)) {
            $clean['ignoredImports'][] = $externalId;
        }
    }

    $allowedTypes = ['Cours', 'TD', 'TP'];
    $allowedPlaceTypes = ['Amphi', 'Salle', 'Labo', 'Autre'];
    $sessionIds = [];
    foreach (array_slice((array) ($data['sessions'] ?? []), 0, 250) as $session) {
        if (!is_array($session)) {
            continue;
        }
        $id = student_timetable_text($session['id'] ?? '', 80);
        $subject = student_timetable_text($session['subject'] ?? '', 120);
        $type = (string) ($session['type'] ?? '');
        $day = (string) ($session['day'] ?? '');
        $startSlot = filter_var($session['startSlot'] ?? null, FILTER_VALIDATE_INT);
        $endSlot = filter_var($session['endSlot'] ?? null, FILTER_VALIDATE_INT);
        if ($id === '' || preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,79}$/', $id) !== 1
            || isset($sessionIds[$id]) || $subject === '' || !in_array($type, $allowedTypes, true)
            || !in_array($day, student_timetable_days(), true)
            || $startSlot === false || $endSlot === false
            || $startSlot < 0 || $endSlot <= $startSlot || $endSlot > count(student_timetable_slots())) {
            throw new InvalidArgumentException('Une séance contient des informations invalides.');
        }
        $sessionIds[$id] = true;

        $customStart = student_timetable_text($session['customStartTime'] ?? '', 5);
        $customEnd = student_timetable_text($session['customEndTime'] ?? '', 5);
        if (($customStart !== '' || $customEnd !== '')
            && (!student_timetable_time_valid($customStart)
                || !student_timetable_time_valid($customEnd)
                || student_timetable_time_minutes($customEnd) <= student_timetable_time_minutes($customStart))) {
            throw new InvalidArgumentException('Vérifiez les horaires personnalisés de chaque séance.');
        }

        $placeType = (string) ($session['placeType'] ?? 'Autre');
        if (!in_array($placeType, $allowedPlaceTypes, true)) {
            $placeType = 'Autre';
        }
        $source = (string) ($session['source'] ?? 'manual');
        if (!in_array($source, ['import', 'manual'], true)) {
            $source = 'manual';
        }

        $clean['sessions'][] = [
            'id' => $id,
            'subject' => $subject,
            'code' => student_timetable_text($session['code'] ?? '', 40),
            'type' => $type,
            'day' => $day,
            'startSlot' => $startSlot,
            'endSlot' => $endSlot,
            'customStartTime' => $customStart,
            'customEndTime' => $customEnd,
            'placeType' => $placeType,
            'placeName' => student_timetable_text($session['placeName'] ?? '', 80),
            'teacher' => student_timetable_text($session['teacher'] ?? '', 100),
            'group' => student_timetable_text($session['group'] ?? '', 80),
            'weeks' => 'ALL',
            'color' => max(0, min(7, (int) ($session['color'] ?? 0))),
            'source' => $source,
            'externalId' => student_timetable_text($session['externalId'] ?? '', 120),
            'editedByStudent' => (bool) ($session['editedByStudent'] ?? false),
        ];
    }

    return $clean;
}

function student_timetable_save(PDO $pdo, int $studentId, string $raw): array
{
    if (strlen($raw) > 524288) {
        throw new InvalidArgumentException('Votre emploi du temps dépasse la taille autorisée.');
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        throw new InvalidArgumentException('Les données de l’emploi du temps sont invalides.');
    }
    $schedule = student_timetable_validate_data($decoded);
    $json = json_encode($schedule, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

    student_timetable_ensure($pdo);
    try {
        $pdo->beginTransaction();
        $exists = $pdo->prepare('SELECT id_etudiant FROM student_timetable WHERE id_etudiant = ? LIMIT 1 FOR UPDATE');
        $exists->execute([$studentId]);
        if ($exists->fetchColumn() !== false) {
            $save = $pdo->prepare(
                'UPDATE student_timetable
                 SET schema_version = 1, schedule_json = ?, updated_at = CURRENT_TIMESTAMP
                 WHERE id_etudiant = ?'
            );
            $save->execute([$json, $studentId]);
        } else {
            $save = $pdo->prepare(
                'INSERT INTO student_timetable (id_etudiant, schema_version, schedule_json)
                 VALUES (?, 1, ?)'
            );
            $save->execute([$studentId, $json]);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        try {
            $retry = $pdo->prepare(
                'UPDATE student_timetable
                 SET schema_version = 1, schedule_json = ?, updated_at = CURRENT_TIMESTAMP
                 WHERE id_etudiant = ?'
            );
            $retry->execute([$json, $studentId]);
            if ($retry->rowCount() > 0) {
                return $schedule;
            }
            $stored = $pdo->prepare('SELECT id_etudiant FROM student_timetable WHERE id_etudiant = ? LIMIT 1');
            $stored->execute([$studentId]);
            if ($stored->fetchColumn() !== false) {
                return $schedule;
            }
        } catch (Throwable) {
            // Preserve the original storage error for the server log.
        }
        error_log('student_timetable_save: ' . $exception->getMessage());
        throw new RuntimeException('Impossible d’enregistrer votre emploi du temps. Réessayez.');
    }

    return $schedule;
}

function student_timetable_place_type(string $place): string
{
    $normalized = mb_strtolower($place);
    if (str_contains($normalized, 'amphi')) {
        return 'Amphi';
    }
    if (str_contains($normalized, 'labo')) {
        return 'Labo';
    }
    if (trim($place) === '') {
        return 'Autre';
    }
    return 'Salle';
}

function student_timetable_import_source(PDO $pdo, int $studentId, array $profile): array
{
    $groupsQuery = $pdo->prepare(
        'SELECT DISTINCT g.semestre, g.type_groupe, g.numero
         FROM groupe_etudiant ge
         INNER JOIN groupe g ON g.id_groupe = ge.id_groupe
         WHERE ge.id_etudiant = ?
         ORDER BY g.semestre, g.type_groupe, g.numero'
    );
    $groupsQuery->execute([$studentId]);
    $groups = [];
    foreach ($groupsQuery->fetchAll() as $row) {
        $label = trim((string) $row['type_groupe'] . ' ' . (string) $row['numero']);
        if (!empty($row['semestre'])) {
            $label .= ' · ' . (string) $row['semestre'];
        }
        if ($label !== '' && !in_array($label, $groups, true)) {
            $groups[] = $label;
        }
    }

    $query = $pdo->prepare(
        'SELECT DISTINCT et.id_emploi, et.id_groupe, et.id_mat, et.id_enseignant,
                et.jour, et.semaine, et.heure_debut, et.heure_fin, et.type_seance, et.salle,
                m.code_ecue, m.description_ecue,
                ens.prenom AS prof_prenom, ens.nom AS prof_nom,
                g.type_groupe, g.numero, g.semestre
         FROM groupe_etudiant ge
         INNER JOIN emploi_temps et ON et.id_groupe = ge.id_groupe
         INNER JOIN matiere m ON m.id_mat = et.id_mat
         LEFT JOIN enseignant ens ON ens.id_enseignant = et.id_enseignant
         INNER JOIN groupe g ON g.id_groupe = et.id_groupe
         WHERE ge.id_etudiant = ? AND et.semaine = 1
         ORDER BY g.semestre, et.jour, et.heure_debut, et.id_emploi'
    );
    $query->execute([$studentId]);

    $items = [];
    $subjects = [];
    foreach ($query->fetchAll() as $row) {
        $subjectName = trim((string) ($row['description_ecue'] ?? ''));
        $subjectCode = trim((string) ($row['code_ecue'] ?? ''));
        $label = $subjectName !== '' ? $subjectName : $subjectCode;
        if ($label === '') {
            continue;
        }
        $subjectId = (string) ($row['id_mat'] ?? '');
        $subjectKey = 'mat:' . $subjectId;
        $subjects[$subjectKey] = [
            'id' => $subjectKey,
            'name' => $label,
            'code' => $subjectCode,
        ];

        $start = substr(trim((string) ($row['heure_debut'] ?? '')), 0, 5);
        $end = substr(trim((string) ($row['heure_fin'] ?? '')), 0, 5);
        $hasTimes = student_timetable_time_valid($start)
            && student_timetable_time_valid($end)
            && student_timetable_time_minutes($end) > student_timetable_time_minutes($start);
        $teacher = trim((string) ($row['prof_prenom'] ?? '') . ' ' . (string) ($row['prof_nom'] ?? ''));
        $group = trim((string) ($row['type_groupe'] ?? '') . ' ' . (string) ($row['numero'] ?? ''));
        $type = match (mb_strtolower(trim((string) ($row['type_seance'] ?? '')))) {
            'td' => 'TD',
            'tp' => 'TP',
            default => 'Cours',
        };
        $place = trim((string) ($row['salle'] ?? ''));
        $session = null;
        if ($hasTimes && in_array((string) $row['jour'], student_timetable_days(), true)) {
            [$startSlot, $endSlot] = student_timetable_import_slots($start, $end);
            $session = [
                'id' => 'import-' . (int) $row['id_emploi'],
                'subject' => $label,
                'code' => $subjectCode,
                'type' => $type,
                'day' => (string) $row['jour'],
                'startSlot' => $startSlot,
                'endSlot' => $endSlot,
                'customStartTime' => $start,
                'customEndTime' => $end,
                'placeType' => student_timetable_place_type($place),
                'placeName' => $place,
                'teacher' => $teacher,
                'group' => $group,
                'weeks' => 'ALL',
                'color' => abs((int) $row['id_mat']) % 8,
                'source' => 'import',
                'externalId' => 'emploi:' . (int) $row['id_emploi'],
                'editedByStudent' => false,
            ];
        }
        $items[] = [
            'externalId' => 'emploi:' . (int) $row['id_emploi'],
            'day' => (string) ($row['jour'] ?? ''),
            'time' => $hasTimes ? $start . ' – ' . $end : '',
            'subject' => $label,
            'code' => $subjectCode,
            'type' => $type,
            'group' => $group,
            'needsPlacement' => !$hasTimes || !in_array((string) ($row['jour'] ?? ''), student_timetable_days(), true),
            'session' => $session,
        ];
    }

    if ($items === []) {
        try {
            $componentsTable = $pdo->query("SHOW TABLES LIKE 'emploi_composante'")->fetchColumn();
            $versionsTable = $pdo->query("SHOW TABLES LIKE 'emploi_version'")->fetchColumn();
            if ($componentsTable && $versionsTable) {
                $components = $pdo->prepare(
                    'SELECT DISTINCT c.id_version, c.id_composante, c.id_mat, c.type_seance,
                            m.code_ecue, m.description_ecue, g.type_groupe, g.numero, g.semestre
                     FROM groupe_etudiant ge
                     INNER JOIN emploi_composante c ON c.id_groupe = ge.id_groupe
                     INNER JOIN emploi_version v ON v.id_version = c.id_version AND v.status = "published"
                     INNER JOIN matiere m ON m.id_mat = c.id_mat
                     INNER JOIN groupe g ON g.id_groupe = ge.id_groupe
                     WHERE ge.id_etudiant = ?
                     ORDER BY g.semestre, m.code_ecue, c.type_seance'
                );
                $components->execute([$studentId]);
                foreach ($components->fetchAll() as $row) {
                    $name = trim((string) ($row['description_ecue'] ?? ''));
                    $code = trim((string) ($row['code_ecue'] ?? ''));
                    $label = $name !== '' ? $name : $code;
                    if ($label === '') {
                        continue;
                    }
                    $subjectKey = 'mat:' . (string) $row['id_mat'];
                    $subjects[$subjectKey] = ['id' => $subjectKey, 'name' => $label, 'code' => $code];
                    $group = trim((string) ($row['type_groupe'] ?? '') . ' ' . (string) ($row['numero'] ?? ''));
                    $items[] = [
                        'externalId' => 'composante:' . (int) $row['id_version'] . ':' . (int) $row['id_composante'],
                        'day' => '',
                        'time' => '',
                        'subject' => $label,
                        'code' => $code,
                        'type' => match (mb_strtolower(trim((string) ($row['type_seance'] ?? '')))) {
                            'td' => 'TD',
                            'tp' => 'TP',
                            default => 'Cours',
                        },
                        'group' => $group,
                        'needsPlacement' => true,
                        'session' => null,
                    ];
                }
            }
        } catch (Throwable $exception) {
            error_log('student_timetable_import_components: ' . $exception->getMessage());
        }
    }

    if ($items === []) {
        try {
            $gradeSubjects = $pdo->prepare(
                'SELECT DISTINCT m.id_mat, m.code_ecue, m.description_ecue
                 FROM note n
                 INNER JOIN matiere m ON m.id_mat = n.id_mat
                 WHERE n.id_etudiant = ?
                 ORDER BY m.code_ecue'
            );
            $gradeSubjects->execute([$studentId]);
            foreach ($gradeSubjects->fetchAll() as $row) {
                $name = trim((string) ($row['description_ecue'] ?? ''));
                $code = trim((string) ($row['code_ecue'] ?? ''));
                $label = $name !== '' ? $name : $code;
                if ($label === '') {
                    continue;
                }
                $subjectKey = 'mat:' . (string) $row['id_mat'];
                $subjects[$subjectKey] = ['id' => $subjectKey, 'name' => $label, 'code' => $code];
                $items[] = [
                    'externalId' => 'matiere:' . (int) $row['id_mat'],
                    'day' => '',
                    'time' => '',
                    'subject' => $label,
                    'code' => $code,
                    'type' => 'Cours',
                    'group' => '',
                    'needsPlacement' => true,
                    'session' => null,
                ];
            }
        } catch (Throwable $exception) {
            error_log('student_timetable_import_subjects: ' . $exception->getMessage());
        }
    }

    $className = trim((string) ($profile['niveau'] ?? ''));
    if ($className !== '' && function_exists('level_label')) {
        $className = level_label($className);
    }
    $specialty = trim((string) ($profile['nom_spec'] ?? ''));
    if ($className !== '' && $specialty !== '') {
        $className .= ' · ' . $specialty;
    }

    return [
        'className' => $className,
        'groups' => array_slice($groups, 0, 8),
        'items' => $items,
        'subjects' => array_values($subjects),
        'hasTimedSessions' => count(array_filter($items, static fn (array $item): bool => !$item['needsPlacement'])) > 0,
    ];
}

function student_timetable_json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function student_timetable_handle_request(PDO $pdo, int $studentId, array $profile): void
{
    $action = (string) ($_POST['action'] ?? '');
    if (!in_array($action, ['student_timetable_save', 'student_timetable_import', 'student_timetable_refresh', 'student_timetable_reset'], true)) {
        return;
    }

    verify_csrf();
    try {
        if ($action === 'student_timetable_save') {
            $schedule = student_timetable_save($pdo, $studentId, (string) ($_POST['schedule'] ?? ''));
            student_timetable_json_response(['ok' => true, 'schedule' => $schedule]);
        }
        if ($action === 'student_timetable_reset') {
            student_timetable_ensure($pdo);
            $delete = $pdo->prepare('DELETE FROM student_timetable WHERE id_etudiant = ?');
            $delete->execute([$studentId]);
            student_timetable_json_response(['ok' => true]);
        }

        $source = student_timetable_import_source($pdo, $studentId, $profile);
        student_timetable_json_response(['ok' => true, 'source' => $source]);
    } catch (InvalidArgumentException $exception) {
        student_timetable_json_response(['ok' => false, 'error' => $exception->getMessage()], 422);
    } catch (Throwable $exception) {
        error_log('student_timetable_request: ' . $exception->getMessage());
        student_timetable_json_response([
            'ok' => false,
            'error' => 'Impossible de récupérer ou d’enregistrer votre emploi du temps. Réessayez.',
        ], 500);
    }
}
