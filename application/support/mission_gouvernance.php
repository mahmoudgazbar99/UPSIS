<?php
declare(strict_types=1);

const GOV_DIR = 'direction-gouvernance-et-pilotage';
const GOV_QUA = 'qualite-evaluation-et-amelioration-continue';
const GOV_CON = 'conseils-et-commissions';
const GOV_TITLES = [
    GOV_DIR => 'Direction et pilotage institutionnel',
    GOV_QUA => 'Qualité et amélioration continue',
    GOV_CON => 'Conseils et commissions',
];
const GOV_ATTENDANCE = ['Présent', 'À distance', 'Absent', 'Excusé'];
const GOV_FIELDS = [
    'indicateur' => [
        'titre' => 'Intitulé', 'domaine' => 'Domaine', 'objectif' => 'Objectif associé',
        'definition' => 'Définition', 'formule' => 'Méthode de calcul', 'unite' => 'Unité',
        'source' => 'Module et source', 'responsable' => 'Responsable de production',
        'frequence' => 'Fréquence de collecte', 'cible' => 'Cible (facultatif)',
    ],
    'mesure' => ['periode' => 'Période de référence', 'valeur' => 'Résultat', 'analyse' => 'Commentaire méthodologique'],
    'reunion' => [
        'titre' => 'Objet', 'instance' => 'Instance organisatrice', 'date' => 'Date et heure',
        'lieu' => 'Lieu ou lien', 'president' => 'Présidence', 'secretaire' => 'Secrétaire (facultatif)',
        'ordre' => 'Ordre du jour', 'documents' => 'Références des documents (facultatif)',
        'modalites' => 'Modalités de participation', 'quorum' => 'Quorum requis (0 si non applicable)',
    ],
    'membre' => ['nom' => 'Nom et prénom', 'fonction' => 'Fonction ou représentation', 'email' => 'Courriel professionnel'],
    'action' => [
        'titre' => 'Action à mener', 'constat' => 'Constat ou recommandation à l’origine',
        'responsable' => 'Responsable', 'echeance' => 'Échéance', 'resultat' => 'Résultat attendu',
    ],
    'pv' => ['texte' => 'Procès-verbal (débats, avis et décisions distincts)'],
    'envoi' => ['canal' => 'Canal et référence de transmission'],
    'realiser' => ['preuve' => 'Réalisation et référence de la preuve'],
    'verifier' => ['controle' => 'Résultat de la vérification d’efficacité'],
];

function gov_check(bool $ok, string $message = 'Opération non autorisée à cette étape.'): void
{
    if (!$ok) {
        throw new DomainException($message);
    }
}

function gov_fields(string $operation, array $input): array
{
    $data = [];
    foreach (GOV_FIELDS[$operation] as $key => $label) {
        $value = $input[$key] ?? '';
        gov_check(is_string($value) && mb_check_encoding($value, 'UTF-8'), 'Saisie incorrecte : ' . $label);
        $value = trim($value);
        $max = match ($key) {
            'texte' => 12000, 'ordre', 'preuve', 'controle', 'analyse', 'constat' => 1500, default => 200,
        };
        gov_check(mb_strlen($value) <= $max && ($value !== '' || in_array($key, ['cible','secretaire','documents'], true)),
            $label . ' : vérifiez la saisie (' . $max . ' caractères maximum).');
        if (in_array($key, ['date','echeance'], true)) {
            $format = $key === 'date' ? 'Y-m-d\TH:i' : 'Y-m-d';
            $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
            gov_check($date && $date->format($format) === $value, 'Date incorrecte.');
        }
        if (($key === 'cible' || $key === 'valeur') && $value !== '') {
            gov_check((bool) preg_match('/^-?\d{1,10}([.,]\d{1,6})?$/D', $value), 'Valeur numérique attendue.');
            $value = str_replace(',', '.', $value);
        }
        $data[$key] = $value;
    }
    return $data;
}

function gov_ensure(PDO $db): void
{
    // Each revision is immutable. The composite key also rejects concurrent edits.
    $db->exec('CREATE TABLE IF NOT EXISTS mission_gouvernance_revision (
        bureau VARCHAR(64) NOT NULL, reference VARCHAR(48) NOT NULL, revision INTEGER NOT NULL,
        nature VARCHAR(20) NOT NULL, statut VARCHAR(48) NOT NULL, contenu TEXT NOT NULL,
        operation VARCHAR(32) NOT NULL, auteur INTEGER NOT NULL, creation TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (bureau, reference, revision)
    )');
}

function gov_rows(PDO $db, string $slug, bool $publishedQuality = false): array
{
    gov_check(isset(GOV_TITLES[$slug]) && (!$publishedQuality || $slug === GOV_DIR));
    $sql = 'SELECT r.* FROM mission_gouvernance_revision r WHERE r.bureau = ?
        AND NOT EXISTS (SELECT 1 FROM mission_gouvernance_revision n
        WHERE n.bureau=r.bureau AND n.reference=r.reference AND n.revision>r.revision)';
    if ($publishedQuality) {
        $sql .= " AND r.nature='indicateur' AND r.statut='Publié'";
    }
    $query = $db->prepare($sql . ' ORDER BY r.creation DESC, r.reference');
    $query->execute([$publishedQuality ? GOV_QUA : $slug]);
    $rows = [];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $row['data'] = json_decode($row['contenu'], true, 32, JSON_THROW_ON_ERROR);
        unset($row['contenu']);
        $rows[$row['reference']] = $row;
    }
    return $rows;
}

function gov_meeting(array &$data, string $status, string $op, array $input): string
{
    $members = &$data['membres'];
    if ($op === 'membre' && $status === 'Prévue') {
        $member = gov_fields($op, $input);
        $member['email'] = strtolower($member['email']);
        gov_check((bool) filter_var($member['email'], FILTER_VALIDATE_EMAIL), 'Courriel incorrect.');
        gov_check(!in_array($member['email'], array_column($members, 'email'), true), 'Membre déjà inscrit.');
        $members[bin2hex(random_bytes(8))] = $member;
        return $status;
    }
    if ($op === 'confirmer' && $status === 'Prévue') {
        gov_check(count($members) >= max(1, (int) $data['quorum']), 'Ajoutez les membres nécessaires au quorum.');
        return 'Confirmée';
    }
    if ($op === 'envoi' && $status === 'Confirmée') {
        $id = $input['membre'] ?? null;
        gov_check(is_string($id) && isset($members[$id]) && !isset($members[$id]['envoi']));
        $members[$id]['canal'] = gov_fields($op, $input)['canal'];
        $members[$id]['envoi'] = date('Y-m-d H:i:s');
        return count(array_column($members, 'envoi')) === count($members) ? 'Convoquée' : $status;
    }
    if ($op === 'tenir' && $status === 'Convoquée') {
        gov_check($data['date'] <= date('Y-m-d\TH:i'), 'La séance n’a pas encore commencé.');
        $present = 0;
        foreach ($members as $id => &$member) {
            $value = $input['presence'][$id] ?? null;
            gov_check(in_array($value, GOV_ATTENDANCE, true), 'Précisez chaque présence.');
            $member['presence'] = $value;
            $present += (int) in_array($value, ['Présent','À distance'], true);
        }
        $data['presents'] = $present;
        return $present >= (int) $data['quorum'] ? 'Tenue' : 'Quorum non atteint';
    }
    if ($op === 'pv' && in_array($status, ['Tenue','Projet de PV'], true)) {
        $data['texte'] = gov_fields($op, $input)['texte'];
        return 'Projet de PV';
    }
    return match ([$status, $op]) {
        ['Projet de PV', 'soumettre'] => 'PV en vérification',
        ['PV en vérification', 'corriger'] => 'Projet de PV',
        ['PV en vérification', 'valider'] => 'PV validé',
        ['PV validé', 'archiver'], ['Quorum non atteint', 'archiver'] => 'Archivée',
        default => throw new DomainException('Étape de réunion incorrecte.'),
    };
}

function gov_save(PDO $db, string $slug, int $actor, array $input): string
{
    gov_check(isset(GOV_TITLES[$slug]) && $actor > 0);
    $op = $input['operation'] ?? '';
    gov_check(is_string($op));
    $ref = $input['reference'] ?? '';
    gov_check(is_string($ref) && preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,47}$/D', $ref) === 1,
        'Référence : 1 à 48 caractères, lettres non accentuées, chiffres, point, tiret ou soulignement.');
    $ref = strtoupper($ref);
    $rows = gov_rows($db, $slug);
    $row = $rows[$ref] ?? null;
    $version = (int) ($row['revision'] ?? 0);
    if (in_array($op, ['indicateur','reunion','action'], true)) {
        gov_check(!$row, 'Référence déjà utilisée.');
        gov_check($op !== 'indicateur' || $slug === GOV_QUA, 'Les indicateurs sont gérés par la cellule qualité.');
        $type = $op;
        $data = gov_fields($op, $input);
        if ($op === 'reunion') {
            gov_check((bool) preg_match('/^\d{1,4}$/D', $data['quorum']), 'Quorum incorrect.');
            $data['membres'] = [];
            $status = 'Prévue';
        } elseif ($op === 'indicateur') {
            $data['mesures'] = [];
            $status = 'À renseigner';
        } else {
            $origin = $input['origine'] ?? '';
            gov_check(is_string($origin));
            if ($origin !== '') {
                $source = $rows[$origin] ?? null;
                if (!$source && $slug === GOV_DIR) {
                    $source = gov_rows($db, GOV_CON)[$origin] ?? gov_rows($db, GOV_QUA)[$origin] ?? null;
                }
                $ok = $source && (
                    ($source['nature'] === 'indicateur' && ($slug !== GOV_DIR || $source['statut'] === 'Publié' || isset($rows[$origin])))
                    || ($source['nature'] === 'reunion' && isset($source['data']['texte'])
                        && in_array($source['statut'], ['PV validé', 'Archivée'], true))
                );
                gov_check((bool) $ok, 'Origine non disponible.');
            }
            gov_check($data['echeance'] >= date('Y-m-d'), 'Échéance antérieure au lancement.');
            $data['origine'] = $origin;
            $status = 'Affectée';
        }
    } else {
        gov_check($row && ($input['revision'] ?? '') === (string) $version, 'Dossier indisponible ou modifié. Actualisez la page.');
        $data = $row['data'];
        $type = $row['nature'];
        $status = $row['statut'];
        if ($type === 'reunion') {
            $status = gov_meeting($data, $status, $op, $input);
        } elseif ($type === 'indicateur') {
            gov_check($slug === GOV_QUA, 'Les indicateurs sont gérés par la cellule qualité.');
            if ($op === 'mesure' && in_array($status, ['À renseigner','Publié','Provisoire'], true)) {
                $measure = gov_fields($op, $input);
                if ($status === 'Provisoire') {
                    array_pop($data['mesures']);
                }
                gov_check(!in_array($measure['periode'], array_column($data['mesures'], 'periode'), true), 'Période déjà publiée.');
                $data['mesures'][] = $measure;
                $status = 'Provisoire';
            } else {
                $status = match ([$status, $op]) {
                    ['Provisoire','controler'] => 'Vérifié',
                    ['Vérifié','valider'] => 'Validé',
                    ['Validé','publier'] => 'Publié',
                    default => throw new DomainException('Étape de validation incorrecte.'),
                };
            }
            $data['mesures'][array_key_last($data['mesures'])]['statut'] = $status;
        } else {
            gov_check($type === 'action');
            $status = match ([$status, $op]) {
                ['Affectée','demarrer'], ['Efficacité non confirmée','demarrer'] => 'En cours',
                ['En cours','realiser'] => 'Réalisée',
                ['Réalisée','confirmer'] => 'Efficacité confirmée',
                ['Réalisée','reprendre'] => 'Efficacité non confirmée',
                ['Efficacité confirmée','cloturer'] => 'Clôturée',
                default => throw new DomainException('Étape d’action incorrecte.'),
            };
            if ($op === 'realiser') {
                $data['preuve'] = gov_fields('realiser', $input)['preuve'];
            } elseif (in_array($op, ['confirmer','reprendre'], true)) {
                $data['controle'] = gov_fields('verifier', $input)['controle'];
            } elseif ($op === 'demarrer') {
                unset($data['preuve'], $data['controle']);
            }
        }
    }
    $query = $db->prepare('INSERT INTO mission_gouvernance_revision
        (bureau,reference,revision,nature,statut,contenu,operation,auteur) VALUES (?,?,?,?,?,?,?,?)');
    $query->execute([$slug,$ref,$version + 1,$type,$status,json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),$op,$actor]);
    return $ref;
}

function gov_invitation(array $row, string $id): string
{
    $d = $row['data'];
    gov_check($row['nature'] === 'reunion' && $row['statut'] !== 'Prévue' && isset($d['membres'][$id]));
    $member = $d['membres'][$id];
    return "UPSIS Gabès — Convocation individuelle : {$row['reference']}\n"
        . "À : {$member['nom']} — {$member['fonction']} ({$member['email']})\n"
        . "Instance : {$d['instance']}\nObjet : {$d['titre']}\nDate : " . str_replace('T',' ', $d['date'])
        . "\nLieu : {$d['lieu']}\nPrésidence : {$d['president']}\nParticipation : {$d['modalites']}"
        . "\nOrdre du jour :\n{$d['ordre']}\nDocuments : {$d['documents']}\n";
}
