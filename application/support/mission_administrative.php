<?php
declare(strict_types=1);

/** CDC VIII art. 44–47, IX art. 23–27, X art. 40. No delegated signature. */
final class MissionAdministrative
{
    public const FINANCE = 'administration-et-finances';
    public const SECRETARIAT = 'secretariat-general';
    public const PERSONNEL = 'personnel';
    public const HUMAN = 'ressources-humaines';
    public const ACCOUNTING = 'comptabilite';
    public const TITLES = [
        self::FINANCE => 'Administration et finances',
        self::SECRETARIAT => 'Secrétariat général',
        self::PERSONNEL => 'Personnel',
        self::HUMAN => 'Ressources humaines',
        self::ACCOUNTING => 'Comptabilité',
    ];
    public const LEAVES = ['Congé annuel', 'Congé de maladie', 'Congé exceptionnel', 'Autorisation d’absence', 'Autre'];
    public const STATES = [
        'depose' => 'Déposée', 'complement' => 'Complément demandé',
        'examine' => 'Examinée par les ressources humaines',
        'attente' => 'En attente de décision de l’autorité compétente',
        'soumis' => 'En attente du contrôle budgétaire', 'insuffisant' => 'Crédit insuffisant',
        'controle' => 'Disponibilité vérifiée · examen administratif requis',
        'externe' => 'Examinée · autorisation externe requise',
        'engage' => 'Engagement enregistré', 'transmis' => 'Transmise à la comptabilité',
        'anomalie' => 'Anomalie signalée par la comptabilité', 'recu' => 'Réception comptable confirmée',
    ];

    // One policy for rendering and enforcing transitions. No action accepts a target state.
    private const FLOW = [
        'demander_piece' => [self::HUMAN, ['depose'], 'complement', 'Demander un complément'],
        'completer' => [self::PERSONNEL, ['complement'], 'depose', 'Renvoyer avec le complément'],
        'examiner' => [self::HUMAN, ['depose'], 'examine', 'Transmettre au secrétariat général'],
        'orienter' => [self::SECRETARIAT, ['examine'], 'attente', 'Consigner la transmission pour décision'],
        'verifier' => [self::FINANCE, ['soumis', 'insuffisant'], 'controle', 'Contrôler le dossier et le crédit'],
        'instruire' => [self::SECRETARIAT, ['controle'], 'externe', 'Consigner l’examen administratif'],
        'engager' => [self::FINANCE, ['externe'], 'engage', 'Enregistrer un engagement autorisé à l’extérieur'],
        'transmettre' => [self::FINANCE, ['engage', 'anomalie'], 'transmis', 'Transmettre à la comptabilité'],
        'signaler' => [self::ACCOUNTING, ['transmis'], 'anomalie', 'Signaler une anomalie'],
        'recevoir' => [self::ACCOUNTING, ['transmis'], 'recu', 'Accuser réception'],
    ];

    public function __construct(private PDO $db, private string $role, private int $actor)
    {
        if (!isset(self::TITLES[$role]) || $actor <= 0) {
            throw new DomainException('Accès non autorisé.');
        }
    }

    public function ensure(): void
    {
        $this->db->exec('CREATE TABLE IF NOT EXISTS mission_budget (
            ref VARCHAR(32) PRIMARY KEY, exercice INTEGER NOT NULL, poste VARCHAR(120) NOT NULL,
            credit BIGINT NOT NULL CHECK (credit > 0), engage BIGINT NOT NULL DEFAULT 0,
            autorite VARCHAR(120) NOT NULL, decision VARCHAR(120) NOT NULL, date_decision DATE NOT NULL,
            auteur BIGINT NOT NULL, cree TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (exercice, poste), CHECK (engage >= 0 AND engage <= credit)
        )');
        $this->db->exec('CREATE TABLE IF NOT EXISTS mission_dossier (
            ref VARCHAR(32) PRIMARY KEY, auteur BIGINT NOT NULL, origine VARCHAR(64) NOT NULL,
            etat VARCHAR(32) NOT NULL, revision INTEGER NOT NULL DEFAULT 1,
            objet VARCHAR(120) NOT NULL, details TEXT NOT NULL, piece VARCHAR(120) NOT NULL,
            debut DATE, fin DATE, budget VARCHAR(32) REFERENCES mission_budget(ref),
            montant BIGINT, urgence VARCHAR(32), disponible BIGINT,
            engagement VARCHAR(120) UNIQUE, autorite VARCHAR(120), decision VARCHAR(120),
            fournisseur VARCHAR(120), date_engagement DATE,
            cree TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CHECK ((budget IS NULL AND debut IS NOT NULL AND fin >= debut AND montant IS NULL)
                OR (budget IS NOT NULL AND montant > 0 AND debut IS NULL AND fin IS NULL))
        )');
        $this->db->exec('CREATE TABLE IF NOT EXISTS mission_historique (
            dossier VARCHAR(32) NOT NULL REFERENCES mission_dossier(ref), revision INTEGER NOT NULL,
            auteur BIGINT NOT NULL, bureau VARCHAR(64) NOT NULL, etat VARCHAR(32) NOT NULL,
            observation TEXT NOT NULL, cree TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (dossier, revision)
        )');
    }

    private function sql(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        return $statement;
    }

    public static function money(int $value): string
    {
        return ($value < 0 ? '−' : '') . intdiv(abs($value), 1000) . ','
            . str_pad((string) (abs($value) % 1000), 3, '0', STR_PAD_LEFT) . ' DT';
    }

    private static function amount(string $text): int
    {
        if (preg_match('/^([0-9]{1,12})(?:[.,]([0-9]{1,3}))?$/D', $text, $matches)) {
            $value = (int) $matches[1] * 1000 + (int) str_pad($matches[2] ?? '', 3, '0');
            if ($value > 0) {
                return $value;
            }
        }
        throw new DomainException('Indiquez un montant positif avec trois décimales au maximum.');
    }

    private static function field(array $data, string $key, int $max = 120, bool $required = true): string
    {
        $text = $data[$key] ?? '';
        if (!is_string($text) || !mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")
            || mb_strlen($text) > $max || ($required && trim($text) === '')) {
            throw new DomainException('Vérifiez les champs obligatoires et la longueur des valeurs.');
        }
        return trim($text);
    }

    private static function date(array $data, string $key): string
    {
        $date = self::field($data, $key, 10);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            throw new DomainException('Date incorrecte.');
        }
        return $date;
    }

    public function budgets(): array
    {
        $fields = match ($this->role) {
            self::FINANCE, self::SECRETARIAT => '*',
            self::HUMAN => 'ref, exercice, poste',
            default => null,
        };
        return $fields ? $this->sql("SELECT $fields FROM mission_budget ORDER BY exercice DESC, poste")->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    private function scope(): array
    {
        return match ($this->role) {
            self::PERSONNEL => ['d.budget IS NULL AND d.auteur = ?', [$this->actor]],
            self::HUMAN => ['(d.budget IS NULL OR d.auteur = ?)', [$this->actor]],
            self::SECRETARIAT => ["(d.budget IS NOT NULL OR d.etat IN ('examine','attente'))", []],
            self::FINANCE => ['d.budget IS NOT NULL', []],
            self::ACCOUNTING => ["d.budget IS NOT NULL AND d.etat IN ('transmis','anomalie','recu')", []],
        };
    }

    public function dossiers(): array
    {
        [$where, $params] = $this->scope();
        $rows = $this->sql("SELECT d.*, b.poste, b.exercice FROM mission_dossier d
            LEFT JOIN mission_budget b ON b.ref = d.budget WHERE $where ORDER BY d.cree DESC, d.ref", $params)
            ->fetchAll(PDO::FETCH_ASSOC);
        $events = $this->sql("SELECT h.* FROM mission_historique h JOIN mission_dossier d ON d.ref = h.dossier
            WHERE $where ORDER BY h.revision", $params);
        $history = [];
        while ($event = $events->fetch(PDO::FETCH_ASSOC)) {
            $history[$event['dossier']][] = $event;
        }
        foreach ($rows as &$row) {
            $row['history'] = $history[$row['ref']] ?? [];
            if ($row['budget'] !== null && !in_array($this->role, [self::FINANCE, self::SECRETARIAT], true)) {
                unset($row['disponible']);
                if ($this->role === self::HUMAN) {
                    unset($row['autorite'], $row['decision'], $row['fournisseur'], $row['engagement']);
                    $row['history'] = [];
                } else {
                    $row['history'] = array_values(array_filter(
                        $row['history'],
                        static fn(array $event): bool => in_array($event['etat'], ['transmis', 'anomalie', 'recu'], true)
                    ));
                }
            }
        }
        return $rows;
    }

    public function actions(array $row): array
    {
        $actions = [];
        foreach (self::FLOW as $key => [$role, $states, , $label]) {
            if ($role === $this->role && in_array($row['etat'], $states, true)
                && ($role === self::PERSONNEL ? (int)$row['auteur'] === $this->actor : (int)$row['auteur'] !== $this->actor)) {
                $actions[$key] = $label;
            }
        }
        return $actions;
    }

    public function handle(array $data): string
    {
        $action = self::field($data, 'action');
        $this->db->beginTransaction();
        try {
            $ref = match ($action) {
                'budget' => $this->budget($data),
                'conge', 'depense' => $this->submit($action, $data),
                default => $this->transition($action, $data),
            };
            $this->db->commit();
            return $ref;
        } catch (Throwable $error) {
            $this->db->rollBack();
            if ($error instanceof PDOException && in_array((string)$error->getCode(), ['23505','23000'], true)) {
                throw new DomainException('Référence ou poste déjà enregistré.');
            }
            throw $error;
        }
    }

    private function budget(array $data): string
    {
        if ($this->role !== self::FINANCE) {
            throw new DomainException('Opération non autorisée.');
        }
        $year = self::field($data, 'exercice', 4);
        $date = self::date($data, 'date_decision');
        if (!preg_match('/^[1-9]\d{3}$/D', $year) || $date > date('Y-m-d')) {
            throw new DomainException('Vérifiez l’exercice et la date de la décision.');
        }
        $ref = 'B-' . bin2hex(random_bytes(8));
        $this->sql('INSERT INTO mission_budget (ref, exercice, poste, credit, autorite, decision, date_decision, auteur)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$ref, $year, self::field($data, 'poste'), self::amount(self::field($data, 'montant')),
            self::field($data, 'autorite'), self::field($data, 'decision'), $date, $this->actor]);
        return $ref;
    }

    private function submit(string $action, array $data): string
    {
        $leave = $action === 'conge';
        if ($this->role !== ($leave ? self::PERSONNEL : self::HUMAN)) {
            throw new DomainException('Opération non autorisée.');
        }
        $ref = ($leave ? 'C-' : 'D-') . bin2hex(random_bytes(8));
        $state = $leave ? 'depose' : 'soumis';
        $subject = self::field($data, 'objet');
        $start = $end = $budget = $amount = $urgency = null;
        if ($leave) {
            $start = self::date($data, 'debut');
            $end = self::date($data, 'fin');
            if ($end < $start || !in_array($subject, self::LEAVES, true)) {
                throw new DomainException('Vérifiez la période et le type de congé.');
            }
        } else {
            $budget = self::field($data, 'budget', 32);
            $amount = self::amount(self::field($data, 'montant'));
            $urgency = self::field($data, 'urgence');
            if (!in_array($urgency, ['Normale', 'Urgente'], true)
                || !$this->sql('SELECT ref FROM mission_budget WHERE ref = ?', [$budget])->fetchColumn()) {
                throw new DomainException('Vérifiez le poste et l’urgence.');
            }
        }
        $this->sql('INSERT INTO mission_dossier (ref, auteur, origine, etat, objet, details, piece, debut, fin, budget, montant, urgence)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$ref, $this->actor, $this->role, $state, $subject,
            self::field($data, 'details', 1000, !$leave), self::field($data, 'piece', 120, !$leave), $start, $end, $budget, $amount, $urgency]);
        $this->record($ref, 1, $state, 'Dépôt de la demande');
        return $ref;
    }

    private function transition(string $action, array $data): string
    {
        [$scope, $params] = $this->scope();
        $ref = self::field($data, 'ref', 32);
        $row = $this->sql("SELECT d.* FROM mission_dossier d WHERE $scope AND d.ref = ?", [...$params, $ref])->fetch(PDO::FETCH_ASSOC);
        if (!$row || !isset($this->actions($row)[$action]) || self::field($data, 'revision') !== (string)$row['revision']) {
            throw new DomainException('Opération non autorisée ou dossier modifié. Actualisez la page.');
        }
        $state = self::FLOW[$action][2];
        $note = self::field($data, 'observation', 500);
        $changes = [];
        if ($action === 'verifier' || $action === 'engager') {
            $amount = (int)$row['montant'];
            // Atomic reservation: an earlier successful check is not a hold on the credit.
            if ($action === 'engager') {
                $date = self::date($data, 'date_engagement');
                if ($date > date('Y-m-d') || self::amount(self::field($data, 'montant')) !== $amount) {
                    throw new DomainException('La date doit être échue et le montant identique à la demande contrôlée.');
                }
                $changes = ['engagement' => self::field($data, 'engagement'), 'autorite' => self::field($data, 'autorite'),
                    'decision' => self::field($data, 'decision'), 'date_engagement' => $date,
                    'fournisseur' => self::field($data, 'fournisseur', 120, false)];
                $reserved = $this->sql('UPDATE mission_budget SET engage = engage + ? WHERE ref = ? AND credit - engage >= CAST(? AS BIGINT)',
                    [$amount, $row['budget'], $amount])->rowCount() === 1;
                if (!$reserved) {
                    $changes = [];
                    $state = 'insuffisant';
                }
            }
            $available = (int)$this->sql('SELECT credit - engage FROM mission_budget WHERE ref = ?', [$row['budget']])->fetchColumn();
            if ($state !== 'engage') {
                $changes['disponible'] = $available;
                if ($amount > $available) {
                    $state = 'insuffisant';
                }
                $note .= ' · Disponible : ' . self::money($available) . ' · Solde prévisionnel : ' . self::money($available - $amount);
            } else {
                $note .= ' · Solde après engagement : ' . self::money($available);
            }
        }
        $changes['etat'] = $state;
        $changes['revision'] = (int)$row['revision'] + 1;
        $set = implode(', ', array_map(static fn($key) => "$key = ?", array_keys($changes)));
        if ($this->sql("UPDATE mission_dossier SET $set WHERE ref = ? AND revision = ?",
            [...array_values($changes), $ref, $row['revision']])->rowCount() !== 1) {
            throw new DomainException('Le dossier a changé. Actualisez la page.');
        }
        $this->record($ref, $changes['revision'], $state, $note);
        return $ref;
    }

    private function record(string $ref, int $revision, string $state, string $note): void
    {
        $this->sql('INSERT INTO mission_historique (dossier, revision, auteur, bureau, etat, observation)
            VALUES (?, ?, ?, ?, ?, ?)', [$ref, $revision, $this->actor, $this->role, $state, $note]);
    }
}
