<?php
declare(strict_types=1);

final class MissionDemandes
{
    public const TYPES = ['Administrative', 'Pédagogique', 'Financière', 'Examens', 'Stages', 'Demandes', 'Institutionnelle', 'Technique'];
    public const ETATS = [
        'draft' => 'Brouillon', 'sent' => 'Soumise', 'received' => 'Reçue', 'working' => 'En cours',
        'waiting' => 'En attente', 'forwarded' => 'Transmise', 'accepted' => 'Validée',
        'rejected' => 'Refusée', 'closed' => 'Clôturée',
    ];
    public const PRIORITES = ['Normale', 'Haute', 'Urgente'];
    public readonly array $services;
    public readonly array $destinations;
    public readonly string $nom;

    public static function internes(array $catalogue): array
    {
        unset($catalogue['espace-diplome'], $catalogue['partenaires-de-stage'], $catalogue['conseils-et-commissions']);
        return array_map(fn($s) => $s['title'], $catalogue);
    }

    public function __construct(private PDO $db, public readonly string $slug, public readonly int $id, array $catalogue)
    {
        $this->services = self::internes($catalogue);
        $this->destinations = array_diff_key($this->services, ['personnel' => true]);
        $nom = $this->sql('SELECT nom FROM service_user WHERE id_service=? AND service_slug=? AND active=1', [$id, $slug])->fetchColumn();
        if ($id < 1 || !isset($this->services[$slug]) || $nom === false) {
            throw new DomainException('Compte non autorisé.');
        }
        $this->nom = trim((string) $nom) ?: $this->services[$slug];
    }

    private function sql(string $sql, array $params): PDOStatement
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public function installer(): void
    {
        $this->db->exec('CREATE TABLE IF NOT EXISTS mission_demande (
            ref VARCHAR(24) PRIMARY KEY, auteur INTEGER NOT NULL, origine VARCHAR(80) NOT NULL, nom TEXT NOT NULL,
            cible VARCHAR(80) NOT NULL, categorie VARCHAR(12) NOT NULL, objet TEXT NOT NULL, description TEXT NOT NULL,
            priorite VARCHAR(16) NOT NULL, piece TEXT, etat VARCHAR(16) NOT NULL, revision INTEGER NOT NULL,
            creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, soumission TIMESTAMP, cloture TIMESTAMP)');
        $this->db->exec('CREATE TABLE IF NOT EXISTS mission_demande_historique (
            ref VARCHAR(24) NOT NULL REFERENCES mission_demande(ref), revision INTEGER NOT NULL,
            auteur INTEGER NOT NULL, origine VARCHAR(80) NOT NULL, cible VARCHAR(80) NOT NULL,
            etat VARCHAR(16) NOT NULL, reponse TEXT NOT NULL, moment TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY(ref, revision))');
        $this->db->exec('CREATE TABLE IF NOT EXISTS mission_demande_notification (
            ref VARCHAR(24) PRIMARY KEY, auteur INTEGER NOT NULL, origine VARCHAR(80) NOT NULL,
            nature TEXT NOT NULL, objet TEXT NOT NULL, contenu TEXT NOT NULL, publication TIMESTAMP NOT NULL,
            creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        $this->db->exec('CREATE TABLE IF NOT EXISTS mission_demande_diffusion (
            ref VARCHAR(24) NOT NULL REFERENCES mission_demande_notification(ref),
            cible VARCHAR(80) NOT NULL, destinataire INTEGER NOT NULL, nom TEXT NOT NULL,
            lecture TIMESTAMP, archivage TIMESTAMP, PRIMARY KEY(ref, destinataire))');
    }

    public function categorie(): string
    {
        return match ($this->slug) {
            'service-technique-et-maintenance', 'informatique-et-systemes-dinformation' => 'DEM-TEC',
            'direction-gouvernance-et-pilotage' => 'DEM-DIR',
            default => 'DEM-PER',
        };
    }

    public function annuaire(): array
    {
        $rows = $this->db->query('SELECT id_service, service_slug, nom FROM service_user WHERE active=1 ORDER BY nom')->fetchAll(PDO::FETCH_ASSOC);
        return array_filter($rows, fn($r) => isset($this->destinations[$r['service_slug']]));
    }

    public function demandes(): array
    {
        return $this->sql("SELECT ref, objet, etat, cible, creation, auteur, origine FROM mission_demande
            WHERE (auteur=? AND origine=?) OR (cible=? AND etat<>'draft') ORDER BY creation DESC, ref",
            [$this->id, $this->slug, $this->slug])->fetchAll(PDO::FETCH_ASSOC);
    }

    public function demande(string $ref, bool $piece = false): array
    {
        $fields = $piece ? 'piece' : 'ref, auteur, origine, nom, cible, categorie, objet, description, priorite, etat,
            revision, creation, soumission, cloture, CASE WHEN piece IS NULL THEN 0 ELSE 1 END AS jointe';
        $row = $this->sql("SELECT $fields FROM mission_demande WHERE ref=? AND
            ((auteur=? AND origine=?) OR (cible=? AND etat<>'draft'))", [$ref, $this->id, $this->slug, $this->slug])->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new DomainException('Demande inaccessible.');
        }
        if (!$piece) {
            $row['historique'] = $this->sql('SELECT * FROM mission_demande_historique WHERE ref=? ORDER BY revision', [$ref])->fetchAll(PDO::FETCH_ASSOC);
        }
        return $row;
    }

    public function transitions(array $row): array
    {
        if ((int) $row['auteur'] === $this->id && $row['origine'] === $this->slug) {
            return match ($row['etat']) {
                'draft' => ['sent'], 'waiting' => ['working'], default => [],
            };
        }
        if ($row['cible'] !== $this->slug || !isset($this->destinations[$this->slug])) {
            return [];
        }
        return match ($row['etat']) {
            'sent', 'forwarded' => ['received'],
            'received' => ['working', 'forwarded'],
            'working' => ['waiting', 'forwarded', 'accepted', 'rejected', 'closed'],
            'waiting' => ['working', 'forwarded'],
            'accepted', 'rejected' => ['closed'],
            default => [],
        };
    }

    private static function texte(string $valeur, int $max): string
    {
        $valeur = trim($valeur);
        if ($valeur === '' || mb_strlen($valeur) > $max) {
            throw new DomainException("Champ obligatoire ou trop long (maximum : $max caractères).");
        }
        return $valeur;
    }

    public function enregistrer(array $p, ?array $fichier = null): string
    {
        $this->db->beginTransaction();
        try {
            $ref = match ($p['action'] ?? '') {
                'creer' => $this->creer($p, $fichier),
                'traiter' => $this->traiter($p),
                'diffuser' => $this->diffuser($p),
                'lire', 'archiver' => $this->consulter($p),
                default => throw new DomainException('Opération inconnue.'),
            };
            $this->db->commit();
            return $ref;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    private function verifierCible(string $slug): void
    {
        if (!isset($this->destinations[$slug]) || $slug === $this->slug ||
            !$this->sql('SELECT 1 FROM service_user WHERE active=1 AND service_slug=?', [$slug])->fetchColumn()) {
            throw new DomainException('Choisissez un autre service disposant d’un compte actif.');
        }
    }

    private function creer(array $p, ?array $fichier): string
    {
        $ref = 'DEM-' . strtoupper(bin2hex(random_bytes(8)));
        $cible = $p['cible'] ?? '';
        $this->verifierCible($cible);
        $priorite = $p['priorite'] ?? '';
        $etat = $p['etat'] ?? '';
        if (!in_array($priorite, self::PRIORITES, true) || !in_array($etat, ['draft', 'sent'], true)) {
            throw new DomainException('Priorité ou état incorrect.');
        }
        $piece = null;
        if ($fichier && ($fichier['error'] ?? null) !== UPLOAD_ERR_NO_FILE) {
            if ($fichier['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($fichier['tmp_name']) ||
                $fichier['size'] > 2097152 || mime_content_type($fichier['tmp_name']) !== 'application/pdf') {
                throw new DomainException('Joignez un fichier PDF de 2 Mo maximum.');
            }
            $piece = base64_encode(file_get_contents($fichier['tmp_name']));
        }
        $this->sql("INSERT INTO mission_demande
            (ref,auteur,origine,nom,cible,categorie,objet,description,priorite,piece,etat,revision,soumission)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,1,CASE WHEN ?='sent' THEN CURRENT_TIMESTAMP ELSE NULL END)",
            [$ref, $this->id, $this->slug, $this->nom, $cible, $this->categorie(), self::texte($p['objet'] ?? '', 160),
                self::texte($p['description'] ?? '', 5000), $priorite, $piece, $etat, $etat]);
        $this->journal($ref, 1, $cible, $etat, '');
        return $ref;
    }

    private function traiter(array $p): string
    {
        $row = $this->demande($p['ref'] ?? '');
        $etat = $p['etat'] ?? '';
        $revision = (int) $row['revision'];
        if (!in_array($etat, $this->transitions($row), true) || $revision !== (int) ($p['revision'] ?? 0)) {
            throw new DomainException('Transition impossible. Actualisez la demande.');
        }
        $cible = $row['cible'];
        if ($etat === 'forwarded') {
            $cible = $p['cible'] ?? '';
            if ($cible === $row['origine']) {
                throw new DomainException('Transmission au service demandeur impossible.');
            }
        }
        if ($etat === 'forwarded' || $etat === 'sent') {
            $this->verifierCible($cible);
        }
        $texte = trim($p['reponse'] ?? '');
        if (in_array($etat, ['accepted', 'rejected'], true)) {
            $texte = 'Décision externe : ' . self::texte($p['decision'] ?? '', 120) . ' — ' . self::texte($texte, 2800);
        } elseif ($texte !== '' || $row['etat'] === 'waiting' || in_array($etat, ['waiting', 'closed', 'forwarded'], true)) {
            $texte = self::texte($texte, 3000);
        }
        $stmt = $this->sql("UPDATE mission_demande SET etat=?, cible=?, revision=revision+1,
            soumission=CASE WHEN ?='sent' THEN CURRENT_TIMESTAMP ELSE soumission END,
            cloture=CASE WHEN ?='closed' THEN CURRENT_TIMESTAMP ELSE cloture END WHERE ref=? AND revision=?",
            [$etat, $cible, $etat, $etat, $row['ref'], $revision]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('Demande déjà modifiée.');
        }
        $this->journal($row['ref'], $revision + 1, $cible, $etat, $texte);
        return $row['ref'];
    }

    private function journal(string $ref, int $revision, string $cible, string $etat, string $texte): void
    {
        $this->sql('INSERT INTO mission_demande_historique (ref,revision,auteur,origine,cible,etat,reponse) VALUES (?,?,?,?,?,?,?)',
            [$ref, $revision, $this->id, $this->slug, $cible, $etat, $texte]);
    }

    private function diffuser(array $p): string
    {
        $nature = $p['nature'] ?? '';
        $date = $p['publication'] ?? '';
        $moment = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $date, new DateTimeZone('Africa/Tunis'));
        if (!in_array($nature, self::TYPES, true) || ($date !== '' && (!$moment || $moment->format('Y-m-d\TH:i') !== $date))) {
            throw new DomainException('Type ou date de publication incorrect.');
        }
        $choix = $p['destinataires'] ?? [];
        $ref = 'NOT-' . strtoupper(bin2hex(random_bytes(8)));
        $this->sql('INSERT INTO mission_demande_notification (ref,auteur,origine,nature,objet,contenu,publication)
            VALUES (?,?,?,?,?,?,COALESCE(?,CURRENT_TIMESTAMP))', [$ref, $this->id, $this->slug, $nature,
                self::texte($p['objet'] ?? '', 160), self::texte($p['contenu'] ?? '', 5000),
                $moment ? $moment->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') : null]);
        $trouves = [];
        $vus = [];
        foreach ($this->annuaire() as $compte) {
            $matches = array_values(array_intersect(['s:' . $compte['service_slug'], 'i:' . $compte['id_service']], $choix));
            if (!$matches) {
                continue;
            }
            $trouves = array_merge($trouves, $matches);
            $destinataire = (int) $compte['id_service'];
            if (isset($vus[$destinataire])) {
                continue;
            }
            $vus[$destinataire] = true;
            $this->sql('INSERT INTO mission_demande_diffusion (ref,cible,destinataire,nom) VALUES (?,?,?,?)',
                [$ref, $compte['service_slug'], $destinataire, $compte['nom']]);
        }
        if (!$vus || array_diff($choix, array_unique($trouves))) {
            throw new DomainException('Sélectionnez des destinataires actifs.');
        }
        return $ref;
    }

    public function notifications(bool $envois): array
    {
        $condition = $envois ? 'n.auteur=? AND n.origine=?' : 'd.destinataire=? AND d.cible=? AND n.publication<=CURRENT_TIMESTAMP';
        return $this->sql("SELECT n.*,d.cible,d.destinataire,d.nom,d.lecture,d.archivage
            FROM mission_demande_notification n JOIN mission_demande_diffusion d ON n.ref=d.ref
            WHERE $condition ORDER BY n.publication DESC,n.ref,d.nom", [$this->id, $this->slug])->fetchAll(PDO::FETCH_ASSOC);
    }

    private function consulter(array $p): string
    {
        $champ = $p['action'] === 'lire' ? 'lecture' : 'archivage';
        $stmt = $this->sql("UPDATE mission_demande_diffusion SET $champ=CURRENT_TIMESTAMP
            WHERE ref=? AND destinataire=? AND cible=? AND $champ IS NULL
            AND ref IN (SELECT ref FROM mission_demande_notification WHERE publication<=CURRENT_TIMESTAMP)",
            [$p['ref'] ?? '', $this->id, $this->slug]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('Notification inaccessible ou déjà traitée.');
        }
        return $p['ref'];
    }
}
