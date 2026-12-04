<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/application/support/student_timetable.php';
require_once dirname(__DIR__) . '/application/pgsql.php';

function timetable_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        exit(1);
    }
}

function timetable_rejects(array $payload, string $message): void
{
    try {
        student_timetable_validate_data($payload);
    } catch (InvalidArgumentException) {
        return;
    }
    timetable_assert(false, $message);
}

$legacy = student_timetable_validate_data([
    'className' => 'Niveau test',
    'groups' => ['TD 1'],
    'sessions' => [[
        'id' => 'legacy-1',
        'subject' => 'Anatomie',
        'type' => 'Cours',
        'day' => 'Lundi',
        'startSlot' => 0,
        'endSlot' => 2,
    ]],
]);
timetable_assert($legacy['schemaVersion'] === 1, 'legacy data is upgraded to version 1');
timetable_assert($legacy['sessions'][0]['endSlot'] === 2, 'multi-slot span is preserved');
timetable_assert($legacy['sessions'][0]['weeks'] === 'ALL', 'week pattern is normalized');
timetable_assert($legacy['sessions'][0]['source'] === 'manual', 'unknown source defaults to manual');

$custom = student_timetable_validate_data([
    'sessions' => [[
        'id' => 'custom-1',
        'subject' => 'Biologie',
        'type' => 'TP',
        'day' => 'Samedi',
        'startSlot' => 1,
        'endSlot' => 3,
        'customStartTime' => '09:20',
        'customEndTime' => '12:10',
        'source' => 'import',
        'externalId' => 'emploi:42',
        'editedByStudent' => true,
    ]],
]);
timetable_assert($custom['sessions'][0]['customStartTime'] === '09:20', 'custom time is retained exactly');
timetable_assert($custom['sessions'][0]['editedByStudent'] === true, 'edited imported session stays marked');
timetable_assert($custom['sessions'][0]['externalId'] === 'emploi:42', 'import identity is retained');

$overlapping = student_timetable_validate_data([
    'sessions' => [
        ['id' => 'a', 'subject' => 'Cours A', 'type' => 'Cours', 'day' => 'Mardi', 'startSlot' => 0, 'endSlot' => 2],
        ['id' => 'b', 'subject' => 'Cours B', 'type' => 'TD', 'day' => 'Mardi', 'startSlot' => 1, 'endSlot' => 3],
    ],
]);
timetable_assert(count($overlapping['sessions']) === 2, 'overlapping sessions are accepted for warning-only display');

$mapped = student_timetable_import_slots('09:20', '12:10');
timetable_assert($mapped === [0, 3], 'custom import times map across every overlapping configured slot');
timetable_assert(count(student_timetable_slots()) === 6, 'the shared weekly slot configuration has six periods');

timetable_rejects([
    'sessions' => [[
        'id' => 'bad-day',
        'subject' => 'Matière',
        'type' => 'Cours',
        'day' => 'Dimanche',
        'startSlot' => 0,
        'endSlot' => 1,
    ]],
], 'invalid day is rejected');
timetable_rejects([
    'sessions' => [[
        'id' => 'bad-time',
        'subject' => 'Matière',
        'type' => 'Cours',
        'day' => 'Jeudi',
        'startSlot' => 0,
        'endSlot' => 1,
        'customStartTime' => '13:45',
        'customEndTime' => '12:45',
    ]],
], 'invalid custom time range is rejected');
timetable_rejects([
    'sessions' => [
        ['id' => 'same', 'subject' => 'Matière A', 'type' => 'Cours', 'day' => 'Lundi', 'startSlot' => 0, 'endSlot' => 1],
        ['id' => 'same', 'subject' => 'Matière B', 'type' => 'TD', 'day' => 'Mardi', 'startSlot' => 1, 'endSlot' => 2],
    ],
], 'duplicate session IDs are rejected');

$postgresDdl = pgsql_sql(
    'CREATE TABLE IF NOT EXISTS student_timetable (
      id_etudiant INT UNSIGNED NOT NULL,
      schema_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
      schedule_json LONGTEXT NOT NULL,
      updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (id_etudiant)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
);
timetable_assert(str_contains($postgresDdl, 'id_etudiant INTEGER NOT NULL'), 'student key DDL adapts to PostgreSQL');
timetable_assert(str_contains($postgresDdl, 'schedule_json TEXT NOT NULL'), 'schedule JSON storage adapts to PostgreSQL');
timetable_assert(!str_contains($postgresDdl, 'ENGINE='), 'MySQL table options are removed for PostgreSQL');

echo "Student timetable validation, migration, overlap, and slot mapping passed.\n";
