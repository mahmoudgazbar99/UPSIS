<?php
declare(strict_types=1);

/**
 * Business rules for the institutional services described in the CDC.
 * These functions do not touch the database.
 */

function cdc_date_ok(string $value): bool
{
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date instanceof DateTime && $date->format('Y-m-d') === $value;
}

function cdc_moment(string $value): ?DateTime
{
    $moment = DateTime::createFromFormat('!Y-m-d H:i', $value);
    if (!$moment instanceof DateTime || $moment->format('Y-m-d H:i') !== $value) {
        return null;
    }
    return $moment;
}

function cdc_ranges_overlap(string $startA, string $endA, string $startB, string $endB): bool
{
    return $startA <= $endB && $startB <= $endA;
}

function cdc_moments_overlap(string $startA, string $endA, string $startB, string $endB): bool
{
    return $startA < $endB && $startB < $endA;
}

/** @param list<array<string, string>> $approved */
function cdc_person_situation(array $approved, string $today): string
{
    foreach ($approved as $leave) {
        if ((string) $leave['date_debut'] <= $today && $today <= (string) $leave['date_fin']) {
            return 'En congé';
        }
    }
    return 'En poste';
}

/** @param array<string, mixed> $leave @param list<array<string, string>> $approved */
function cdc_leave_errors(array $leave, array $approved): array
{
    $errors = [];
    $start = trim((string) ($leave['date_debut'] ?? ''));
    $end = trim((string) ($leave['date_fin'] ?? ''));
    $reason = trim((string) ($leave['motif'] ?? ''));
    if (!cdc_date_ok($start)) {
        $errors['date_debut'] = 'Indiquez une date de début valide.';
    }
    if (!cdc_date_ok($end) || (cdc_date_ok($start) && $end < $start)) {
        $errors['date_fin'] = 'La fin du congé doit être le même jour ou un jour plus tard.';
    }
    if (mb_strlen($reason) < 2) {
        $errors['motif'] = 'Indiquez le motif du congé.';
    }
    if (!isset($errors['date_debut'], $errors['date_fin'])) {
        foreach ($approved as $existing) {
            if (cdc_ranges_overlap($start, $end, (string) $existing['date_debut'], (string) $existing['date_fin'])) {
                $errors['date_debut'] = 'Ce congé chevauche un congé déjà accepté.';
                break;
            }
        }
    }
    return $errors;
}

/** @param array<string, mixed> $entry */
function cdc_entry_errors(array $entry): array
{
    $errors = [];
    $amount = str_replace(',', '.', trim((string) ($entry['montant'] ?? '')));
    $debit = trim((string) ($entry['compte_debit'] ?? ''));
    $credit = trim((string) ($entry['compte_credit'] ?? ''));
    if (trim((string) ($entry['journal'] ?? '')) === '') {
        $errors['journal'] = 'Choisissez un journal.';
    }
    if (mb_strlen(trim((string) ($entry['libelle'] ?? ''))) < 2) {
        $errors['libelle'] = 'Indiquez le libellé.';
    }
    if (!is_numeric($amount) || (float) $amount <= 0) {
        $errors['montant'] = 'Le montant doit être supérieur à zéro.';
    }
    if ($debit === '') {
        $errors['compte_debit'] = 'Indiquez le compte débité.';
    }
    if ($credit === '' || ($debit !== '' && strcasecmp($debit, $credit) === 0)) {
        $errors['compte_credit'] = 'Le compte crédité doit être différent du compte débité.';
    }
    return $errors;
}

/** @param array<string, mixed> $entry */
function cdc_entry_locked(array $entry): bool
{
    return (string) ($entry['statut'] ?? '') === 'Validée';
}

/** @return array{quantity: int, errors: array<string, string>} */
function cdc_stock_apply(int $quantity, string $nature, int $amount, string $beneficiary): array
{
    $errors = [];
    if (!in_array($nature, ['Entrée', 'Sortie', 'Retour'], true)) {
        $errors['nature'] = 'Choisissez entrée, sortie ou retour.';
    }
    if ($amount <= 0) {
        $errors['quantite'] = 'La quantité doit être supérieure à zéro.';
    }
    if ($nature === 'Sortie' && trim($beneficiary) === '') {
        $errors['beneficiaire'] = 'Une sortie doit nommer la personne ou le service qui reçoit l’article.';
    }
    if ($nature === 'Sortie' && $amount > $quantity) {
        $errors['quantite'] = 'La sortie dépasse la quantité disponible.';
    }
    $next = $quantity;
    if ($errors === []) {
        if ($nature === 'Sortie') {
            $next -= $amount;
        } else {
            $next += $amount;
        }
    }
    return ['quantity' => $next, 'errors' => $errors];
}

/** @param array<string, mixed> $reservation @param list<array<string, string>> $existing */
function cdc_reservation_errors(array $reservation, array $existing): array
{
    $errors = [];
    $start = cdc_moment(trim((string) ($reservation['debut'] ?? '')));
    $end = cdc_moment(trim((string) ($reservation['fin'] ?? '')));
    if ($start === null) {
        $errors['debut'] = 'Indiquez le début au format jour et heure.';
    }
    if ($end === null || ($start !== null && $end <= $start)) {
        $errors['fin'] = 'La fin doit être après le début.';
    }
    if ($start !== null && $end !== null) {
        $startText = $start->format('Y-m-d H:i');
        $endText = $end->format('Y-m-d H:i');
        foreach ($existing as $row) {
            if (cdc_moments_overlap($startText, $endText, (string) $row['debut'], (string) $row['fin'])) {
                $errors['debut'] = 'Cet équipement est déjà réservé sur ce créneau.';
                break;
            }
        }
    }
    return $errors;
}

/** @param array<string, mixed> $intervention */
function cdc_intervention_errors(array $intervention): array
{
    $errors = [];
    if ((string) ($intervention['situation'] ?? '') === 'Réalisée' && mb_strlen(trim((string) ($intervention['rapport'] ?? ''))) < 8) {
        $errors['rapport'] = 'Une intervention réalisée doit décrire ce qui a été fait.';
    }
    return $errors;
}

function cdc_loan_errors(string $situation, string $reader): array
{
    $errors = [];
    if ($situation !== 'Disponible') {
        $errors['document'] = 'Ce document n’est pas disponible au prêt.';
    }
    if (mb_strlen(trim($reader)) < 2) {
        $errors['lecteur'] = 'Indiquez le nom du lecteur.';
    }
    return $errors;
}

function cdc_return_errors(string $situation): array
{
    if ($situation !== 'Emprunté') {
        return ['document' => 'Ce document n’est pas sorti en prêt.'];
    }
    return [];
}

/** @param array<string, mixed> $incident */
function cdc_incident_errors(array $incident): array
{
    $errors = [];
    if ((string) ($incident['situation'] ?? '') === 'Résolu' && mb_strlen(trim((string) ($incident['resolution'] ?? ''))) < 8) {
        $errors['resolution'] = 'La résolution doit expliquer ce qui a été fait.';
    }
    return $errors;
}

/** @param array<string, mixed> $action */
function cdc_quality_errors(array $action): array
{
    $errors = [];
    if (mb_strlen(trim((string) ($action['sujet'] ?? ''))) < 2) {
        $errors['sujet'] = 'Indiquez le sujet.';
    }
    if (!cdc_date_ok(trim((string) ($action['echeance'] ?? '')))) {
        $errors['echeance'] = 'Indiquez une échéance valide.';
    }
    if (!in_array((string) ($action['situation'] ?? ''), ['Ouvert', 'En suivi', 'Clôturé'], true)) {
        $errors['situation'] = 'Choisissez une situation.';
    }
    return $errors;
}

/** @param array<string, mixed> $decision */
function cdc_decision_errors(array $decision, bool $alreadyValidated): array
{
    if ($alreadyValidated) {
        return ['situation' => 'Une décision validée ne peut plus être réécrite.'];
    }
    $errors = [];
    if (mb_strlen(trim((string) ($decision['sujet'] ?? ''))) < 2) {
        $errors['sujet'] = 'Indiquez le sujet.';
    }
    return $errors;
}

/** @param array<string, mixed> $person @param list<string> $emails */
function cdc_graduate_errors(array $person, array $emails): array
{
    $errors = [];
    $email = strtolower(trim((string) ($person['email'] ?? '')));
    if (mb_strlen(trim((string) ($person['nom'] ?? ''))) < 2) {
        $errors['nom'] = 'Indiquez le nom.';
    }
    if (!preg_match('/^\d{4}$/', trim((string) ($person['promotion'] ?? '')))) {
        $errors['promotion'] = 'Indiquez l’année de promotion sur quatre chiffres.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Indiquez une adresse électronique valide.';
    } else {
        $known = array_map(static fn (string $item): string => strtolower($item), $emails);
        if (in_array($email, $known, true)) {
            $errors['email'] = 'Cette adresse est déjà inscrite parmi les diplômés.';
        }
    }
    return $errors;
}

/** @param array<string, mixed> $exam @param list<array<string, string>> $existing */
function cdc_exam_overlap(array $exam, array $existing): array
{
    $errors = [];
    $room = trim((string) ($exam['salle'] ?? ''));
    $start = cdc_moment(trim((string) ($exam['debut'] ?? '')));
    $end = cdc_moment(trim((string) ($exam['fin'] ?? '')));
    if ($room === '') {
        $errors['salle'] = 'Indiquez la salle.';
    }
    if ($start === null || $end === null || $end <= $start) {
        $errors['debut'] = 'Indiquez un créneau valide.';
        return $errors;
    }
    $startText = $start->format('Y-m-d H:i');
    $endText = $end->format('Y-m-d H:i');
    foreach ($existing as $row) {
        if (strcasecmp($room, trim((string) $row['salle'])) !== 0) {
            continue;
        }
        if (cdc_moments_overlap($startText, $endText, (string) $row['debut'], (string) $row['fin'])) {
            $errors['salle'] = 'Cette salle accueille déjà une épreuve sur ce créneau.';
            break;
        }
    }
    return $errors;
}

/** @param array<string, mixed> $contract @param list<array<string, string>> $existing */
function cdc_contract_errors(array $contract, array $existing): array
{
    $errors = [];
    $start = trim((string) ($contract['date_debut'] ?? ''));
    $end = trim((string) ($contract['date_fin'] ?? ''));
    if (!cdc_date_ok($start)) {
        $errors['date_debut'] = 'Indiquez le début du contrat.';
    }
    if (!cdc_date_ok($end) || (cdc_date_ok($start) && $end < $start)) {
        $errors['date_fin'] = 'La fin du contrat doit être après le début.';
    }
    if (!in_array((string) ($contract['nature'] ?? ''), ['Permanent', 'Vacataire', 'Personnel administratif', 'Personnel technique'], true)) {
        $errors['nature'] = 'Choisissez la nature du contrat.';
    }
    if (!isset($errors['date_debut'], $errors['date_fin'])) {
        foreach ($existing as $row) {
            if (cdc_ranges_overlap($start, $end, (string) $row['date_debut'], (string) $row['date_fin'])) {
                $errors['date_debut'] = 'Ce contrat chevauche un autre contrat de la même personne.';
                break;
            }
        }
    }
    return $errors;
}

/** @return array{gap: int, errors: array<string, string>} */
function cdc_inventory_gap(int $system, int $counted, string $reason): array
{
    $gap = $counted - $system;
    $errors = [];
    if ($counted < 0) {
        $errors['compte'] = 'Le comptage ne peut pas être négatif.';
    }
    if ($gap !== 0 && mb_strlen(trim($reason)) < 8) {
        $errors['motif'] = 'Un écart de stock doit être expliqué avant d’être accepté.';
    }
    return ['gap' => $gap, 'errors' => $errors];
}

function cdc_library_hold_errors(string $situation, string $reader): array
{
    $errors = [];
    if ($situation === 'Disponible') {
        $errors['document'] = 'Le document est disponible : enregistrez un prêt plutôt qu’une réservation.';
    } elseif ($situation !== 'Emprunté') {
        $errors['document'] = 'Seuls les documents déjà empruntés peuvent être réservés.';
    }
    if (mb_strlen(trim($reader)) < 2) {
        $errors['lecteur'] = 'Indiquez qui réserve le document.';
    }
    return $errors;
}

/** @param array<string, mixed> $licence */
function cdc_licence_errors(array $licence): array
{
    $errors = [];
    $start = trim((string) ($licence['debut'] ?? ''));
    $end = trim((string) ($licence['fin'] ?? ''));
    if (mb_strlen(trim((string) ($licence['titre'] ?? ''))) < 2) {
        $errors['titre'] = 'Indiquez le titre de la ressource.';
    }
    if (!cdc_date_ok($start)) {
        $errors['debut'] = 'Indiquez le début de la licence.';
    }
    if (!cdc_date_ok($end) || (cdc_date_ok($start) && $end < $start)) {
        $errors['fin'] = 'La licence ne peut pas se terminer avant son début.';
    }
    return $errors;
}

/** @param array<string, mixed> $piece */
function cdc_accreditation_errors(array $piece): array
{
    $errors = [];
    if (mb_strlen(trim((string) ($piece['reference'] ?? ''))) < 2) {
        $errors['reference'] = 'Indiquez la référence du critère.';
    }
    if (!in_array((string) ($piece['situation'] ?? ''), ['Disponible', 'À actualiser', 'Manquante'], true)) {
        $errors['situation'] = 'Choisissez une situation connue.';
    }
    return $errors;
}

/** @param array<string, int> $counts */
function cdc_direction_report(array $counts): string
{
    $words = [
        'personnel' => ['personne', 'personnes'],
        'ecritures' => ['écriture', 'écritures'],
        'articles' => ['article', 'articles'],
        'documents' => ['document', 'documents'],
        'decisions' => ['décision', 'décisions'],
        'examens' => ['épreuve', 'épreuves'],
    ];
    $lines = [];
    foreach ($counts as $key => $count) {
        $number = (int) $count;
        $pair = $words[$key] ?? [(string) $key, (string) $key];
        $lines[] = $number . ' ' . ($number > 1 ? $pair[1] : $pair[0]);
    }
    return implode('. ', $lines) . '.';
}

/** @param array<string, mixed> $element */
function cdc_pay_element_errors(array $element): array
{
    $errors = [];
    $amount = str_replace(',', '.', trim((string) ($element['montant'] ?? '')));
    if (mb_strlen(trim((string) ($element['libelle'] ?? ''))) < 2) {
        $errors['libelle'] = 'Indiquez l’élément.';
    }
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', trim((string) ($element['periode'] ?? '')))) {
        $errors['periode'] = 'Indiquez la période au format année-mois.';
    }
    if (!is_numeric($amount) || (float) $amount <= 0) {
        $errors['montant'] = 'Le montant doit être supérieur à zéro.';
    }
    return $errors;
}

/** @param array<string, mixed> $session */
function cdc_exam_locked(array $session): bool
{
    return (string) ($session['statut'] ?? '') === 'Verrouillée';
}
