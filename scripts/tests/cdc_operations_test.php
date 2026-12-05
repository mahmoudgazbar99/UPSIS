<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
require $root . '/application/support/cdc_operations.php';

$failures = [];
$expect = static function (bool $ok, string $message) use (&$failures): void {
    if (!$ok) {
        $failures[] = $message;
    }
};

$leave = cdc_leave_errors(
    ['date_debut' => '2026-03-10', 'date_fin' => '2026-03-01', 'motif' => 'Repos'],
    []
);
$expect(isset($leave['date_fin']), 'A leave that ends before it starts must be refused.');

$overlap = cdc_leave_errors(
    ['date_debut' => '2026-03-10', 'date_fin' => '2026-03-12', 'motif' => 'Repos'],
    [['date_debut' => '2026-03-11', 'date_fin' => '2026-03-15']]
);
$expect(isset($overlap['date_debut']), 'Approved leave must not overlap another approved leave.');

$entry = cdc_entry_errors([
    'journal' => 'Journal de caisse',
    'libelle' => 'Frais',
    'montant' => '0',
    'compte_debit' => 'Caisse',
    'compte_credit' => 'Caisse',
]);
$expect(isset($entry['montant'], $entry['compte_credit']), 'A zero entry on the same account must be refused.');
$expect(cdc_entry_errors([
    'journal' => 'Journal de caisse',
    'libelle' => 'Encaissement',
    'montant' => '120.500',
    'compte_debit' => 'Caisse',
    'compte_credit' => 'Produits de formation',
]) === [], 'A balanced entry must be accepted.');
$expect(cdc_entry_locked(['statut' => 'Validée']) === true, 'A validated entry stays locked.');

$stock = cdc_stock_apply(4, 'Sortie', 5, '');
$expect($stock['errors'] !== [], 'A stock exit cannot pass the available quantity or omit the recipient.');
$expect(cdc_stock_apply(4, 'Sortie', 2, 'Laboratoire de soins')['quantity'] === 2, 'A valid exit lowers the stock.');
$expect(cdc_stock_apply(4, 'Entrée', 3, '')['quantity'] === 7, 'An entry raises the stock.');

$reservation = cdc_reservation_errors(
    ['debut' => '2026-04-02 08:00', 'fin' => '2026-04-02 10:00'],
    [['debut' => '2026-04-02 09:00', 'fin' => '2026-04-02 11:00']]
);
$expect($reservation !== [], 'Two reservations of the same equipment cannot overlap.');

$expect(cdc_intervention_errors(['situation' => 'Réalisée', 'rapport' => ' ']) !== [], 'A finished intervention needs a report.');
$expect(cdc_loan_errors('Emprunté', 'Amira') !== [], 'An already borrowed document cannot be lent again.');
$expect(cdc_loan_errors('Disponible', 'Amira') === [], 'An available document can be lent.');
$expect(cdc_return_errors('Disponible') !== [], 'A document that is not out cannot be returned.');
$expect(cdc_incident_errors(['situation' => 'Résolu', 'resolution' => 'ok']) !== [], 'Resolving an incident needs a real note.');
$expect(cdc_quality_errors(['sujet' => 'Délais', 'echeance' => '2026-13-01', 'situation' => 'Ouvert']) !== [], 'A quality action needs a real date.');
$expect(cdc_decision_errors(['sujet' => 'Budget', 'situation' => 'Validée'], true) !== [], 'A validated decision cannot be rewritten.');
$expect(cdc_graduate_errors(['nom' => 'Sami', 'promotion' => '2025', 'email' => 'sami@upsis.tn'], ['sami@upsis.tn']) !== [], 'A graduate email cannot be registered twice.');
$expect(cdc_exam_overlap(
    ['salle' => 'Amphi 1', 'debut' => '2026-06-01 08:00', 'fin' => '2026-06-01 10:00'],
    [['salle' => 'Amphi 1', 'debut' => '2026-06-01 09:30', 'fin' => '2026-06-01 11:00']]
) !== [], 'Two exams cannot share a room at the same time.');

$contract = cdc_contract_errors(
    ['date_debut' => '2026-01-01', 'date_fin' => '2026-06-30', 'nature' => 'Permanent'],
    [['date_debut' => '2026-06-01', 'date_fin' => '2026-12-31']]
);
$expect($contract !== [], 'A contract cannot overlap another contract for the same person.');

$inventory = cdc_inventory_gap(10, 8, '');
$expect($inventory['gap'] === -2 && $inventory['errors'] !== [], 'A stock gap needs a written reason before it can be accepted.');
$expect(cdc_inventory_gap(10, 10, '')['errors'] === [], 'A matching count does not need a reason.');

$expect(cdc_library_hold_errors('Disponible', 'Amira') !== [], 'An available document is lent, not reserved.');
$expect(cdc_library_hold_errors('Emprunté', 'Amira') === [], 'A borrowed document can be reserved.');
$expect(cdc_licence_errors(['titre' => 'Revue', 'debut' => '2026-01-01', 'fin' => '2025-12-31']) !== [], 'A licence cannot end before it starts.');
$expect(cdc_accreditation_errors(['reference' => '', 'situation' => 'Autre']) !== [], 'An accreditation piece needs a reference and a known situation.');
$report = cdc_direction_report(['personnel' => 2, 'ecritures' => 0, 'articles' => 4]);
$expect(str_contains($report, '2 personnes') && str_contains($report, '0 écriture'), 'The direction report names every count it receives.');
$expect(cdc_pay_element_errors(['libelle' => 'Heures', 'periode' => '2026-13', 'montant' => '0']) !== [], 'A pay element needs a real period and a positive amount.');
$expect(cdc_exam_locked(['statut' => 'Verrouillée']) === true, 'A locked exam session cannot be changed.');
$expect(cdc_exam_overlap(
    ['salle' => 'Amphi 1', 'debut' => '2026-06-01 08:00', 'fin' => '2026-06-01 10:00'],
    [['salle' => 'Amphi 1', 'debut' => '2026-06-01 10:00', 'fin' => '2026-06-01 11:00']]
) === [], 'An exam may start at the minute the previous one ends.');
$expect(cdc_person_situation([['date_debut' => '2026-03-01', 'date_fin' => '2026-03-05']], '2026-03-10') === 'En poste', 'A finished leave puts the person back at work.');
$expect(cdc_person_situation([['date_debut' => '2026-03-01', 'date_fin' => '2026-03-15']], '2026-03-10') === 'En congé', 'A current leave keeps the person away.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo "cdc operations ok\n";
