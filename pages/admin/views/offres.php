<?php
require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['admin']);
$pdo  = Database::connect();

/* IMPORTANT : checkAuth retourne $user['id'] (pas id_utilisateur) */
$idAdmin = (int)($user['id'] ?? 0);

if ($idAdmin <= 0) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Admin introuvable.']);
        exit;
    }
    die("Admin introuvable.");
}

/*==========================================================
HELPERS
==========================================================*/

function aoJson(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function aoEscape(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function aoLogoUrl(?string $logo): string
{
    if (empty($logo)) return BASE_URL . 'assets/images/default-company.png';
    if (str_starts_with($logo, 'http')) return $logo;
    if (str_contains($logo, '/') || str_contains($logo, '\\')) {
        return rtrim(BASE_URL, '/') . '/' . ltrim($logo, '/');
    }
    return rtrim(BASE_URL, '/') . '/uploads/entreprises/' . ltrim($logo, '/');
}

function aoLibelleContrat(string $v): string
{
    return [
        'cdi' => 'CDI',
        'cdd' => 'CDD',
        'stage' => 'Stage',
        'freelance' => 'Freelance',
        'temps_partiel' => 'Temps partiel',
    ][$v] ?? ucfirst($v);
}

function aoLibelleNiveau(string $v): string
{
    return [
        'debutant' => 'Débutant',
        'junior' => 'Junior',
        'intermediaire' => 'Intermédiaire',
        'senior' => 'Senior',
        'expert' => 'Expert',
    ][$v] ?? ucfirst($v);
}

function aoLibelleStatut(string $v): string
{
    return [
        'active' => 'Active',
        'fermee' => 'Fermée',
        'expiree' => 'Expirée',
        'brouillon' => 'Brouillon',
    ][$v] ?? ucfirst($v);
}

function aoLibelleDocument(string $v): string
{
    return [
        'cv' => 'CV',
        'diplome' => 'Diplôme',
        'certificat_travail' => 'Certificat de travail',
        'attestation_stage' => 'Attestation de stage',
        'lettre_recommandation' => 'Lettre de recommandation',
        'carte_identite' => 'Carte d\'identité',
        'autre' => 'Autre',
    ][$v] ?? ucfirst($v);
}

function aoLibelleStatutCandidature(string $v): string
{
    return [
        'en_attente' => 'En attente',
        'consultee' => 'Consultée',
        'en_etude' => 'En étude',
        'preselection' => 'Présélection',
        'entretien' => 'Entretien',
        'test_technique' => 'Test technique',
        'negociation' => 'Négociation',
        'acceptee' => 'Acceptée',
        'refusee' => 'Refusée',
        'retiree' => 'Retirée',
    ][$v] ?? ucfirst($v);
}

/*==========================================================
DÉTECTION COLONNES OPTIONNELLES (salaire/nombre_postes)
==========================================================*/

/**
 * Vérifie si une colonne existe dans une table donnée.
 * Mis en cache pour éviter les requêtes répétées.
 */
function aoHasColumn(PDO $pdo, string $table, string $column): bool
{
    static $cache = [];
    $key = $table . '.' . $column;
    if (isset($cache[$key])) return $cache[$key];

    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
              AND COLUMN_NAME = ?
        ");
        $stmt->execute([$table, $column]);
        $cache[$key] = ((int)$stmt->fetchColumn()) > 0;
    } catch (Throwable $e) {
        $cache[$key] = false;
    }
    return $cache[$key];
}

/*==========================================================
RÉCUPÉRATION DÉTAIL COMPLET D'UNE OFFRE
==========================================================*/

/**
 * Retourne l'offre + entreprise + créateur, ou null.
 * N'expose PAS le niveau_experience global comme un fait réel.
 */
function aoGetOffre(PDO $pdo, int $idOffre): ?array
{
    $hasSalaire = aoHasColumn($pdo, 'offres_emploi', 'salaire_min');
    $selectSalaire = $hasSalaire
        ? "o.salaire_min, o.salaire_max, o.devise,"
        : "NULL AS salaire_min, NULL AS salaire_max, NULL AS devise,";

    $sql = "
        SELECT o.*,
               {$selectSalaire}
               e.nom AS entreprise_nom, e.logo AS entreprise_logo,
               e.secteur AS entreprise_secteur, e.adresse AS entreprise_adresse,
               e.email AS entreprise_email, e.telephone AS entreprise_telephone,
               e.site_web AS entreprise_site_web, e.description AS entreprise_description,
               e.statut_verification AS entreprise_statut,
               u.nom AS createur_nom, u.prenom AS createur_prenom,
               u.email AS createur_email
        FROM offres_emploi o
        INNER JOIN entreprises e ON e.id_entreprise = o.id_entreprise
        LEFT JOIN utilisateurs u ON u.id_utilisateur = o.id_createur
        WHERE o.id_offre = ?
        LIMIT 1
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idOffre]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/**
 * Retourne les postes d'une offre avec leurs compétences, documents,
 * et nombre de candidatures (+ répartition par statut).
 */
function aoGetPostesAvecDetails(PDO $pdo, int $idOffre): array
{
    /* 1. Postes */
    $stmt = $pdo->prepare("
        SELECT id_poste, titre_poste, nombre_de_candidats_voulus,
               description, profil_recherche, niveau_experience
        FROM postes_offre
        WHERE id_offre = ?
        ORDER BY id_poste ASC
    ");
    $stmt->execute([$idOffre]);
    $postes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($postes)) return [];

    $idsPostes = array_map(fn($p) => (int)$p['id_poste'], $postes);
    $ph = implode(',', array_fill(0, count($idsPostes), '?'));

    /* 2. Compétences par poste (batch) */
    $stmt = $pdo->prepare("
        SELECT oc.id_poste, c.id_competence, c.nom_competence
        FROM offre_competences oc
        INNER JOIN competences c ON c.id_competence = oc.id_competence
        WHERE oc.id_poste IN ($ph)
        ORDER BY c.nom_competence ASC
    ");
    $stmt->execute($idsPostes);
    $compsParPoste = [];
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $compsParPoste[(int)$r['id_poste']][] = [
            'id_competence'  => (int)$r['id_competence'],
            'nom_competence' => $r['nom_competence'],
        ];
    }

    /* 3. Documents requis par poste (batch) */
    $stmt = $pdo->prepare("
        SELECT id_poste, type_document, obligatoire, ordre
        FROM offre_documents_requis
        WHERE id_poste IN ($ph)
        ORDER BY id_poste ASC, ordre ASC
    ");
    $stmt->execute($idsPostes);
    $docsParPoste = [];
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $docsParPoste[(int)$r['id_poste']][] = [
            'type_document'      => $r['type_document'],
            'type_document_lbl'  => aoLibelleDocument($r['type_document']),
            'obligatoire'        => (int)$r['obligatoire'],
        ];
    }

    /* 4. Nombre total de candidatures par poste (batch) */
    $stmt = $pdo->prepare("
        SELECT id_poste, COUNT(*) AS nb
        FROM candidatures
        WHERE id_poste IN ($ph) AND archive = 0
        GROUP BY id_poste
    ");
    $stmt->execute($idsPostes);
    $nbCandParPoste = [];
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $nbCandParPoste[(int)$r['id_poste']] = (int)$r['nb'];
    }

    /* 5. Répartition par statut pour chaque poste (batch) */
    $stmt = $pdo->prepare("
        SELECT id_poste, statut, COUNT(*) AS nb
        FROM candidatures
        WHERE id_poste IN ($ph) AND archive = 0
        GROUP BY id_poste, statut
    ");
    $stmt->execute($idsPostes);
    $repartitionParPoste = [];
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $id = (int)$r['id_poste'];
        $repartitionParPoste[$id][$r['statut']] = (int)$r['nb'];
    }

    /* Assemblage */
    foreach ($postes as &$p) {
        $idP = (int)$p['id_poste'];

        $repartition = [];
        foreach (($repartitionParPoste[$idP] ?? []) as $st => $nb) {
            $repartition[] = [
                'statut'     => $st,
                'statut_lbl' => aoLibelleStatutCandidature($st),
                'nb'         => $nb,
            ];
        }

        $p['competences']          = $compsParPoste[$idP] ?? [];
        $p['documents']            = $docsParPoste[$idP] ?? [];
        $p['nb_candidatures']      = $nbCandParPoste[$idP] ?? 0;
        $p['repartition_statuts']  = $repartition;
        $p['niveau_experience_lbl'] = aoLibelleNiveau($p['niveau_experience']);
    }
    unset($p);

    return $postes;
}

/*==========================================================
ROUTEUR POST
==========================================================*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = trim((string)($_POST['action'] ?? ''));

    try {

        /*==================================================
        STATS
        ==================================================*/
        if ($action === 'get_stats') {

            $stats = [
                'total' => 0, 'active' => 0, 'fermee' => 0,
                'expiree' => 0, 'brouillon' => 0,
                'total_postes' => 0, 'total_candidatures' => 0,
            ];

            $stmt = $pdo->query("SELECT statut, COUNT(*) AS nb FROM offres_emploi GROUP BY statut");
            while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $st = $r['statut'];
                $nb = (int)$r['nb'];
                if (isset($stats[$st])) $stats[$st] = $nb;
                $stats['total'] += $nb;
            }

            $stats['total_postes'] = (int)$pdo->query("SELECT COUNT(*) FROM postes_offre")->fetchColumn();
            $stats['total_candidatures'] = (int)$pdo->query("SELECT COUNT(*) FROM candidatures WHERE archive = 0")->fetchColumn();

            aoJson(['success' => true, 'stats' => $stats]);
        }

        /*==================================================
        LISTE
        ==================================================*/
        if ($action === 'get_list') {

            $q          = trim((string)($_POST['q'] ?? ''));
            $statut     = trim((string)($_POST['statut'] ?? ''));
            $contrat    = trim((string)($_POST['type_contrat'] ?? ''));
            $teletravail = trim((string)($_POST['teletravail'] ?? ''));  /* '', '1', '0' */
            $lieu       = trim((string)($_POST['lieu'] ?? ''));
            $limit      = min(100, max(10, (int)($_POST['limit'] ?? 30)));
            $offset     = max(0, (int)($_POST['offset'] ?? 0));

            $hasNombrePostes = aoHasColumn($pdo, 'offres_emploi', 'nombre_postes');
            $colNombrePostes = $hasNombrePostes ? "o.nombre_postes" : "(SELECT COUNT(*) FROM postes_offre po WHERE po.id_offre = o.id_offre)";

            $sql = "
                SELECT o.*,
                       e.nom AS entreprise_nom, e.logo AS entreprise_logo,
                       {$colNombrePostes} AS nombre_postes_affiche,
                       (SELECT COUNT(DISTINCT po.id_poste) FROM postes_offre po WHERE po.id_offre = o.id_offre) AS nombre_postes_reels,
                       (SELECT COUNT(DISTINCT c.id_candidature) FROM candidatures c WHERE c.id_offre = o.id_offre AND c.archive = 0) AS nombre_candidatures
                FROM offres_emploi o
                INNER JOIN entreprises e ON e.id_entreprise = o.id_entreprise
                WHERE 1=1
            ";
            $params = [];

            if ($q !== '') {
                $sql .= " AND (o.titre LIKE ? OR e.nom LIKE ? OR o.lieu LIKE ?)";
                $like = '%' . $q . '%';
                $params[] = $like; $params[] = $like; $params[] = $like;
            }

            if (in_array($statut, ['active','fermee','expiree','brouillon'], true)) {
                $sql .= " AND o.statut = ?";
                $params[] = $statut;
            }

            if (in_array($contrat, ['cdi','cdd','stage','freelance','temps_partiel'], true)) {
                $sql .= " AND o.type_contrat = ?";
                $params[] = $contrat;
            }

            if ($teletravail === '1' || $teletravail === '0') {
                $sql .= " AND o.teletravail = ?";
                $params[] = (int)$teletravail;
            }

            if ($lieu !== '') {
                $sql .= " AND o.lieu LIKE ?";
                $params[] = '%' . $lieu . '%';
            }

            $sql .= " ORDER BY o.date_publication DESC, o.id_offre DESC LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $offres = array_map(function ($o) {
                return [
                    'id_offre'         => (int)$o['id_offre'],
                    'titre'            => $o['titre'],
                    'lieu'             => $o['lieu'],
                    'type_contrat'     => $o['type_contrat'],
                    'type_contrat_lbl' => aoLibelleContrat($o['type_contrat']),
                    'teletravail'      => (int)$o['teletravail'],
                    'statut'           => $o['statut'],
                    'statut_lbl'       => aoLibelleStatut($o['statut']),
                    'date_publication' => $o['date_publication'],
                    'date_limite'      => $o['date_limite'],
                    'nombre_postes'    => (int)$o['nombre_postes_reels'],
                    'nombre_candidatures' => (int)$o['nombre_candidatures'],
                    'date_limite_proche' => (
                        $o['statut'] === 'active' &&
                        strtotime($o['date_limite']) >= time() &&
                        strtotime($o['date_limite']) - time() < 7 * 86400
                    ),
                    'entreprise' => [
                        'id'   => (int)$o['id_entreprise'],
                        'nom'  => $o['entreprise_nom'] ?? 'Entreprise',
                        'logo' => aoLogoUrl($o['entreprise_logo'] ?? null),
                    ],
                ];
            }, $rows);

            aoJson([
                'success' => true,
                'offres'  => $offres,
                'count'   => count($offres),
                'limit'   => $limit,
                'offset'  => $offset,
            ]);
        }

        /*==================================================
        DÉTAIL
        ==================================================*/
        if ($action === 'get_detail') {

            $idOffre = (int)($_POST['id_offre'] ?? 0);
            if ($idOffre <= 0) aoJson(['success' => false, 'message' => 'Offre invalide.']);

            $offre = aoGetOffre($pdo, $idOffre);
            if (!$offre) aoJson(['success' => false, 'message' => 'Offre introuvable.']);

            $postes = aoGetPostesAvecDetails($pdo, $idOffre);

            /* Nombre total candidatures offre */
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM candidatures WHERE id_offre = ? AND archive = 0");
            $stmt->execute([$idOffre]);
            $totalCand = (int)$stmt->fetchColumn();

            aoJson([
                'success' => true,
                'offre' => [
                    'id_offre'         => (int)$offre['id_offre'],
                    'titre'            => $offre['titre'],
                    'description'      => $offre['description'],
                    'missions'         => $offre['missions'],
                    'profil_recherche' => $offre['profil_recherche'],
                    'avantages'        => $offre['avantages'],
                    'lieu'             => $offre['lieu'],
                    'type_contrat'     => $offre['type_contrat'],
                    'type_contrat_lbl' => aoLibelleContrat($offre['type_contrat']),
                    'salaire_min'      => $offre['salaire_min'] !== null ? (int)$offre['salaire_min'] : null,
                    'salaire_max'      => $offre['salaire_max'] !== null ? (int)$offre['salaire_max'] : null,
                    'devise'           => $offre['devise'] ?: 'BIF',
                    'date_publication' => $offre['date_publication'],
                    'date_limite'      => $offre['date_limite'],
                    'statut'           => $offre['statut'],
                    'statut_lbl'       => aoLibelleStatut($offre['statut']),
                    'teletravail'      => (int)$offre['teletravail'],
                    'created_at'       => $offre['created_at'],
                    'updated_at'       => $offre['updated_at'],
                    'nombre_postes'    => count($postes),
                    'nombre_candidatures' => $totalCand,

                    'entreprise' => [
                        'id'          => (int)$offre['id_entreprise'],
                        'nom'         => $offre['entreprise_nom'],
                        'logo'        => aoLogoUrl($offre['entreprise_logo']),
                        'secteur'     => $offre['entreprise_secteur'],
                        'adresse'     => $offre['entreprise_adresse'],
                        'email'       => $offre['entreprise_email'],
                        'telephone'   => $offre['entreprise_telephone'],
                        'site_web'    => $offre['entreprise_site_web'],
                        'description' => $offre['entreprise_description'],
                        'statut'      => $offre['entreprise_statut'],
                    ],
                    'createur' => $offre['createur_nom'] ? [
                        'nom'   => trim(($offre['createur_prenom'] ?? '') . ' ' . $offre['createur_nom']),
                        'email' => $offre['createur_email'],
                    ] : null,
                    'postes' => array_map(function ($p) {
                        return [
                            'id_poste'                  => (int)$p['id_poste'],
                            'titre_poste'               => $p['titre_poste'],
                            'nombre_de_candidats_voulus'=> (int)$p['nombre_de_candidats_voulus'],
                            'description'               => $p['description'],
                            'profil_recherche'          => $p['profil_recherche'],
                            'niveau_experience'         => $p['niveau_experience'],
                            'niveau_experience_lbl'     => $p['niveau_experience_lbl'],
                            'competences'               => $p['competences'],
                            'documents'                 => $p['documents'],
                            'nb_candidatures'           => $p['nb_candidatures'],
                            'repartition_statuts'       => $p['repartition_statuts'],
                        ];
                    }, $postes),
                ],
            ]);
        }

        /*==================================================
        CANDIDATURES D'UN POSTE
        ==================================================*/
        if ($action === 'get_candidatures') {

            $idPoste = (int)($_POST['id_poste'] ?? 0);
            if ($idPoste <= 0) aoJson(['success' => false, 'message' => 'Poste invalide.']);

            $stmt = $pdo->prepare("
                SELECT c.id_candidature, c.statut, c.date_candidature,
                       u.nom, u.prenom, u.email
                FROM candidatures c
                INNER JOIN utilisateurs u ON u.id_utilisateur = c.id_utilisateur
                WHERE c.id_poste = ? AND c.archive = 0
                ORDER BY c.date_candidature DESC
                LIMIT 200
            ");
            $stmt->execute([$idPoste]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $cands = array_map(function ($c) {
                return [
                    'id_candidature'  => (int)$c['id_candidature'],
                    'candidat'        => trim(($c['prenom'] ?? '') . ' ' . ($c['nom'] ?? '')),
                    'email'           => $c['email'],
                    'statut'          => $c['statut'],
                    'statut_lbl'      => aoLibelleStatutCandidature($c['statut']),
                    'date_candidature'=> $c['date_candidature'],
                ];
            }, $rows);

            aoJson(['success' => true, 'candidatures' => $cands]);
        }

        /*==================================================
        FERMER
        ==================================================*/
        if ($action === 'close_offre') {

            $idOffre = (int)($_POST['id_offre'] ?? 0);
            if ($idOffre <= 0) aoJson(['success' => false, 'message' => 'Offre invalide.']);

            $stmt = $pdo->prepare("SELECT statut FROM offres_emploi WHERE id_offre = ? LIMIT 1");
            $stmt->execute([$idOffre]);
            $statut = $stmt->fetchColumn();
            if ($statut === false) aoJson(['success' => false, 'message' => 'Offre introuvable.']);
            if ($statut !== 'active') aoJson(['success' => false, 'message' => 'Seule une offre active peut être fermée.']);

            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("UPDATE offres_emploi SET statut='fermee', updated_at=NOW() WHERE id_offre=? AND statut='active'");
                $stmt->execute([$idOffre]);
                if ($stmt->rowCount() === 0) throw new RuntimeException("Impossible de fermer cette offre.");
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }

            aoJson(['success' => true, 'message' => 'Offre fermée.']);
        }

        /*==================================================
        RÉACTIVER
        ==================================================*/
        if ($action === 'reactivate_offre') {

            $idOffre = (int)($_POST['id_offre'] ?? 0);
            if ($idOffre <= 0) aoJson(['success' => false, 'message' => 'Offre invalide.']);

            $stmt = $pdo->prepare("SELECT statut, date_limite FROM offres_emploi WHERE id_offre = ? LIMIT 1");
            $stmt->execute([$idOffre]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) aoJson(['success' => false, 'message' => 'Offre introuvable.']);

            if (!in_array($row['statut'], ['fermee','expiree'], true)) {
                aoJson(['success' => false, 'message' => 'Seule une offre fermée ou expirée peut être réactivée.']);
            }

            if ($row['date_limite'] < date('Y-m-d')) {
                aoJson([
                    'success' => false,
                    'message' => 'Impossible de réactiver : la date limite (' . date('d/m/Y', strtotime($row['date_limite'])) . ') est dépassée. Modifiez d\'abord la date limite.',
                ]);
            }

            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("UPDATE offres_emploi SET statut='active', updated_at=NOW() WHERE id_offre=? AND statut IN ('fermee','expiree')");
                $stmt->execute([$idOffre]);
                if ($stmt->rowCount() === 0) throw new RuntimeException("Impossible de réactiver cette offre.");
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }

            aoJson(['success' => true, 'message' => 'Offre réactivée.']);
        }

        /*==================================================
        MODIFIER (offres_emploi uniquement)
        ==================================================*/
        if ($action === 'update_offre') {

            $idOffre = (int)($_POST['id_offre'] ?? 0);
            if ($idOffre <= 0) aoJson(['success' => false, 'message' => 'Offre invalide.']);

            /* Vérifier existence */
            $stmt = $pdo->prepare("SELECT id_offre FROM offres_emploi WHERE id_offre = ? LIMIT 1");
            $stmt->execute([$idOffre]);
            if (!$stmt->fetchColumn()) aoJson(['success' => false, 'message' => 'Offre introuvable.']);

            $titre        = trim((string)($_POST['titre'] ?? ''));
            $description  = trim((string)($_POST['description'] ?? ''));
            $missions     = trim((string)($_POST['missions'] ?? ''));
            $profil       = trim((string)($_POST['profil_recherche'] ?? ''));
            $avantages    = trim((string)($_POST['avantages'] ?? ''));
            $lieu         = trim((string)($_POST['lieu'] ?? ''));
            $contrat      = trim((string)($_POST['type_contrat'] ?? ''));
            $dateLimite   = trim((string)($_POST['date_limite'] ?? ''));
            $statut       = trim((string)($_POST['statut'] ?? ''));
            $teletravail  = (int)($_POST['teletravail'] ?? 0) === 1 ? 1 : 0;
            $salaireMin   = isset($_POST['salaire_min']) && $_POST['salaire_min'] !== '' ? (int)$_POST['salaire_min'] : null;
            $salaireMax   = isset($_POST['salaire_max']) && $_POST['salaire_max'] !== '' ? (int)$_POST['salaire_max'] : null;
            $devise       = trim((string)($_POST['devise'] ?? 'BIF'));

            /* Validation */
            if ($titre === '' || mb_strlen($titre) > 150)  aoJson(['success' => false, 'message' => 'Titre invalide.']);
            if ($description === '')                        aoJson(['success' => false, 'message' => 'Description obligatoire.']);
            if ($lieu === '' || mb_strlen($lieu) > 150)     aoJson(['success' => false, 'message' => 'Lieu invalide.']);

            if (!in_array($contrat, ['cdi','cdd','stage','freelance','temps_partiel'], true)) {
                aoJson(['success' => false, 'message' => 'Type de contrat invalide.']);
            }
            if (!in_array($statut, ['active','fermee','expiree','brouillon'], true)) {
                aoJson(['success' => false, 'message' => 'Statut invalide.']);
            }

            $d = DateTime::createFromFormat('Y-m-d', $dateLimite);
            if (!$d || $d->format('Y-m-d') !== $dateLimite) {
                aoJson(['success' => false, 'message' => 'Date limite invalide.']);
            }

            if ($salaireMin !== null && $salaireMax !== null && $salaireMin > $salaireMax) {
                aoJson(['success' => false, 'message' => 'Le salaire minimum ne peut pas être supérieur au salaire maximum.']);
            }

            if ($statut === 'active' && $dateLimite < date('Y-m-d')) {
                aoJson(['success' => false, 'message' => 'Impossible d\'activer une offre dont la date limite est passée.']);
            }

            if (mb_strlen($devise) > 10) $devise = 'BIF';

            /* Update — colonnes dynamiques selon existence */
            $hasSalaire = aoHasColumn($pdo, 'offres_emploi', 'salaire_min');

            $pdo->beginTransaction();
            try {
                if ($hasSalaire) {
                    $stmt = $pdo->prepare("
                        UPDATE offres_emploi
                        SET titre=?, description=?, missions=?, profil_recherche=?,
                            avantages=?, lieu=?, type_contrat=?, date_limite=?, statut=?,
                            teletravail=?, salaire_min=?, salaire_max=?, devise=?,
                            updated_at=NOW()
                        WHERE id_offre=?
                    ");
                    $stmt->execute([
                        $titre, $description, $missions ?: null, $profil ?: null,
                        $avantages ?: null, $lieu, $contrat, $dateLimite, $statut,
                        $teletravail, $salaireMin, $salaireMax, $devise,
                        $idOffre,
                    ]);
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE offres_emploi
                        SET titre=?, description=?, missions=?, profil_recherche=?,
                            avantages=?, lieu=?, type_contrat=?, date_limite=?, statut=?,
                            teletravail=?, updated_at=NOW()
                        WHERE id_offre=?
                    ");
                    $stmt->execute([
                        $titre, $description, $missions ?: null, $profil ?: null,
                        $avantages ?: null, $lieu, $contrat, $dateLimite, $statut,
                        $teletravail, $idOffre,
                    ]);
                }
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }

            aoJson(['success' => true, 'message' => 'Offre modifiée.']);
        }

        /*==================================================
        SUPPRIMER
        ==================================================*/
        if ($action === 'delete_offre') {

            $idOffre = (int)($_POST['id_offre'] ?? 0);
            if ($idOffre <= 0) aoJson(['success' => false, 'message' => 'Offre invalide.']);

            $stmt = $pdo->prepare("SELECT id_offre FROM offres_emploi WHERE id_offre = ? LIMIT 1");
            $stmt->execute([$idOffre]);
            if (!$stmt->fetchColumn()) aoJson(['success' => false, 'message' => 'Offre introuvable.']);

            $pdo->beginTransaction();
            try {
                /* DELETE déclenche : postes_offre → offre_competences + offre_documents_requis + candidatures */
                $stmt = $pdo->prepare("DELETE FROM offres_emploi WHERE id_offre = ?");
                $stmt->execute([$idOffre]);
                if ($stmt->rowCount() === 0) throw new RuntimeException("Impossible de supprimer cette offre.");
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }

            aoJson(['success' => true, 'message' => 'Offre supprimée.']);
        }

        aoJson(['success' => false, 'message' => 'Action inconnue.']);

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        aoJson(['success' => false, 'message' => $e->getMessage()], 500);
    }
}

/*==========================================================
RENDU HTML (fragment)
==========================================================*/
$baseUrl = defined('BASE_URL') ? BASE_URL : '/reseau/';
$hasSalaireCol = aoHasColumn($pdo, 'offres_emploi', 'salaire_min');
?>
<link rel="stylesheet" href="<?= $baseUrl ?>assets/css/admin/offres.css">

<div class="ao-page" id="adminOffresPage"
     data-view-url="<?= $baseUrl ?>pages/admin/views/offres.php"
     data-has-salaire="<?= $hasSalaireCol ? '1' : '0' ?>">

    <!-- ========== STATS ========== -->
    <section class="ao-stats" id="aoStats">
        <article class="ao-stat">
            <div class="ao-stat-icon ao-stat-icon--navy"><i class="fa-solid fa-briefcase"></i></div>
            <div class="ao-stat-body">
                <span class="ao-stat-label">Toutes les offres</span>
                <strong class="ao-stat-value" id="aoStatTotal">—</strong>
            </div>
        </article>
        <article class="ao-stat">
            <div class="ao-stat-icon ao-stat-icon--green"><i class="fa-solid fa-circle-check"></i></div>
            <div class="ao-stat-body">
                <span class="ao-stat-label">Actives</span>
                <strong class="ao-stat-value" id="aoStatActive">—</strong>
            </div>
        </article>
        <article class="ao-stat">
            <div class="ao-stat-icon ao-stat-icon--slate"><i class="fa-solid fa-circle-xmark"></i></div>
            <div class="ao-stat-body">
                <span class="ao-stat-label">Fermées</span>
                <strong class="ao-stat-value" id="aoStatFermee">—</strong>
            </div>
        </article>
        <article class="ao-stat">
            <div class="ao-stat-icon ao-stat-icon--orange"><i class="fa-solid fa-hourglass-end"></i></div>
            <div class="ao-stat-body">
                <span class="ao-stat-label">Expirées</span>
                <strong class="ao-stat-value" id="aoStatExpiree">—</strong>
            </div>
        </article>
        <article class="ao-stat">
            <div class="ao-stat-icon ao-stat-icon--purple"><i class="fa-solid fa-pen-to-square"></i></div>
            <div class="ao-stat-body">
                <span class="ao-stat-label">Brouillons</span>
                <strong class="ao-stat-value" id="aoStatBrouillon">—</strong>
            </div>
        </article>
    </section>

    <!-- ========== TOOLBAR ========== -->
    <section class="ao-toolbar">
        <div class="ao-search">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" id="aoSearch" placeholder="Rechercher une offre, une entreprise ou un lieu...">
        </div>
        <div class="ao-filters">
            <select id="aoFilterStatut" class="ao-select">
                <option value="">Tous les statuts</option>
                <option value="active">Active</option>
                <option value="fermee">Fermée</option>
                <option value="expiree">Expirée</option>
                <option value="brouillon">Brouillon</option>
            </select>
            <select id="aoFilterContrat" class="ao-select">
                <option value="">Tous les contrats</option>
                <option value="cdi">CDI</option>
                <option value="cdd">CDD</option>
                <option value="stage">Stage</option>
                <option value="freelance">Freelance</option>
                <option value="temps_partiel">Temps partiel</option>
            </select>
            <select id="aoFilterTeletravail" class="ao-select">
                <option value="">Tous modes</option>
                <option value="1">Télétravail</option>
                <option value="0">Présentiel</option>
            </select>
            <input type="text" id="aoFilterLieu" class="ao-input" placeholder="Lieu...">
            <button type="button" class="ao-btn-reset" id="aoResetFilters" title="Réinitialiser">
                <i class="fa-solid fa-rotate-left"></i> Réinitialiser
            </button>
        </div>
    </section>

    <!-- ========== LISTE ========== -->
    <section class="ao-list-wrap">
        <div class="ao-list" id="aoList">
            <div class="ao-loading">
                <div class="ao-spinner"></div>
                <span>Chargement des offres...</span>
            </div>
        </div>
        <div class="ao-load-more-wrap" id="aoLoadMoreWrap" hidden>
            <button type="button" class="ao-btn-load-more" id="aoLoadMore">
                <i class="fa-solid fa-circle-down"></i> Charger plus
            </button>
        </div>
    </section>

    <!-- ========== MODAL DÉTAIL ========== -->
    <div class="ao-modal" id="aoDetailModal" aria-hidden="true">
        <div class="ao-modal-backdrop" data-close-detail></div>
        <div class="ao-modal-content ao-modal-content--large" role="dialog" aria-modal="true">
            <header class="ao-modal-head">
                <h2>Détail de l'offre</h2>
                <button type="button" class="ao-modal-close" data-close-detail aria-label="Fermer">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </header>
            <div class="ao-modal-body" id="aoDetailBody"></div>
        </div>
    </div>

    <!-- ========== MODAL CANDIDATURES ========== -->
    <div class="ao-modal" id="aoCandsModal" aria-hidden="true">
        <div class="ao-modal-backdrop" data-close-cands></div>
        <div class="ao-modal-content" role="dialog" aria-modal="true">
            <header class="ao-modal-head">
                <h2 id="aoCandsTitle">Candidatures</h2>
                <button type="button" class="ao-modal-close" data-close-cands aria-label="Fermer">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </header>
            <div class="ao-modal-body" id="aoCandsBody"></div>
        </div>
    </div>

    <!-- ========== MODAL ÉDITION ========== -->
    <div class="ao-modal" id="aoEditModal" aria-hidden="true">
        <div class="ao-modal-backdrop" data-close-edit></div>
        <div class="ao-modal-content ao-modal-content--large" role="dialog" aria-modal="true">
            <header class="ao-modal-head">
                <h2>Modifier la campagne</h2>
                <button type="button" class="ao-modal-close" data-close-edit aria-label="Fermer">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </header>
            <div class="ao-modal-body">
                <div class="ao-edit-notice">
                    <i class="fa-solid fa-circle-info"></i>
                    <span>
                        Les <strong>postes</strong>, <strong>compétences</strong> et
                        <strong>documents requis</strong> sont gérés par le recruteur
                        et ne sont pas modifiables ici.
                    </span>
                </div>
                <form id="aoEditForm" class="ao-form">
                    <input type="hidden" name="id_offre" id="aoEditIdOffre">

                    <div class="ao-form-row">
                        <label>Titre *</label>
                        <input type="text" name="titre" id="aoEditTitre" required maxlength="150">
                    </div>

                    <div class="ao-form-row ao-form-row--2">
                        <div>
                            <label>Type de contrat *</label>
                            <select name="type_contrat" id="aoEditContrat" required>
                                <option value="cdi">CDI</option>
                                <option value="cdd">CDD</option>
                                <option value="stage">Stage</option>
                                <option value="freelance">Freelance</option>
                                <option value="temps_partiel">Temps partiel</option>
                            </select>
                        </div>
                        <div>
                            <label>Statut *</label>
                            <select name="statut" id="aoEditStatut" required>
                                <option value="active">Active</option>
                                <option value="fermee">Fermée</option>
                                <option value="expiree">Expirée</option>
                                <option value="brouillon">Brouillon</option>
                            </select>
                        </div>
                    </div>

                    <div class="ao-form-row ao-form-row--2">
                        <div>
                            <label>Lieu *</label>
                            <input type="text" name="lieu" id="aoEditLieu" required maxlength="150">
                        </div>
                        <div>
                            <label>Date limite *</label>
                            <input type="date" name="date_limite" id="aoEditDateLimite" required>
                        </div>
                    </div>

                    <div class="ao-form-row" id="aoEditSalaireRow">
                        <div class="ao-form-row--3">
                            <div>
                                <label>Salaire minimum</label>
                                <input type="number" name="salaire_min" id="aoEditSalaireMin" min="0" step="1" placeholder="Ex. 200000">
                            </div>
                            <div>
                                <label>Salaire maximum</label>
                                <input type="number" name="salaire_max" id="aoEditSalaireMax" min="0" step="1" placeholder="Ex. 500000">
                            </div>
                            <div>
                                <label>Devise</label>
                                <input type="text" name="devise" id="aoEditDevise" maxlength="10" value="BIF">
                            </div>
                        </div>
                    </div>

                    <div class="ao-form-row">
                        <label>Télétravail</label>
                        <select name="teletravail" id="aoEditTeletravail">
                            <option value="0">Présentiel uniquement</option>
                            <option value="1">Télétravail possible</option>
                        </select>
                    </div>

                    <div class="ao-form-row">
                        <label>Description *</label>
                        <textarea name="description" id="aoEditDescription" rows="4" required></textarea>
                    </div>

                    <div class="ao-form-row">
                        <label>Missions</label>
                        <textarea name="missions" id="aoEditMissions" rows="3"></textarea>
                    </div>

                    <div class="ao-form-row">
                        <label>Profil recherché</label>
                        <textarea name="profil_recherche" id="aoEditProfil" rows="3"></textarea>
                    </div>

                    <div class="ao-form-row">
                        <label>Avantages</label>
                        <textarea name="avantages" id="aoEditAvantages" rows="2"></textarea>
                    </div>
                </form>
            </div>
            <footer class="ao-modal-foot">
                <button type="button" class="ao-btn ao-btn-light" data-close-edit>Annuler</button>
                <button type="submit" class="ao-btn ao-btn-primary" form="aoEditForm" id="aoEditSubmit">
                    <i class="fa-solid fa-check"></i> Enregistrer
                </button>
            </footer>
        </div>
    </div>

    <!-- ========== MODAL CONFIRMATION ========== -->
    <div class="ao-modal" id="aoConfirmModal" aria-hidden="true">
        <div class="ao-modal-backdrop" data-close-confirm></div>
        <div class="ao-modal-content ao-modal-content--sm" role="dialog" aria-modal="true">
            <div class="ao-confirm-icon" id="aoConfirmIcon">
                <i class="fa-solid fa-circle-question"></i>
            </div>
            <h3 id="aoConfirmTitle">Confirmation</h3>
            <div id="aoConfirmMessage" class="ao-confirm-msg">Êtes-vous sûr ?</div>
            <div class="ao-confirm-actions">
                <button type="button" class="ao-btn ao-btn-light" data-close-confirm>Annuler</button>
                <button type="button" class="ao-btn ao-btn-danger" id="aoConfirmOk">Confirmer</button>
            </div>
        </div>
    </div>

    <!-- ========== TOAST ========== -->
    <div class="ao-toast-container" id="aoToastContainer"></div>
</div>

<script src="<?= $baseUrl ?>assets/js/admin/offres.js"></script>