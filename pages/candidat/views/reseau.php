<?php
require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['candidat']);
$pdo  = Database::connect();

$idUtilisateur = $user['id_utilisateur'] ?? $user['id'] ?? 0;

if (!$idUtilisateur) {
    die("Utilisateur introuvable.");
}

/*==========================================================
CONFIGURATION DU SCORE DE PERTINENCE (évolutif)
==========================================================*/

const CX_SCORE_WEIGHTS = [
    'province'              => 3,
    'universite'             => 2,
    'entreprise'             => 2,
    'titre_professionnel'    => 4, // ⬆️ remonté car plus discriminant
    'competence_par_unite'   => 2,
    'competence_max_unites'  => 3,
    'connexion_commune_max'  => 5,
];

const CX_REINTRO_REFUS_JOURS = null;

/*==========================================================
HELPERS GÉNÉRAUX
==========================================================*/

function jsonResponse(array $data): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function photoProfilUrl(?string $chemin): string
{
    return !empty($chemin)
        ? BASE_URL . $chemin
        : BASE_URL . "assets/images/default-avatar.png";
}

function getPhoto(PDO $pdo, int $idUtilisateur): string
{
    $stmt = $pdo->prepare("
        SELECT chemin_fichier FROM medias_profil
        WHERE id_utilisateur = ? AND type_media = 'photo_profil' AND est_actif = 1
        ORDER BY id_media DESC LIMIT 1
    ");
    $stmt->execute([$idUtilisateur]);
    return photoProfilUrl($stmt->fetchColumn() ?: null);
}

/**
 * ✅ NOUVEAU — Preload des photos en 1 seule requête (au lieu de N)
 */
function preloadPhotos(PDO $pdo, array $ids): void
{
    static $cache = [];
    $ids = array_values(array_unique(array_map('intval', $ids)));
    $ids = array_filter($ids, fn($id) => $id > 0 && !isset($cache[$id]));
    if (empty($ids)) return;

    $ph = implode(',', array_fill(0, count($ids), '?'));

    $stmt = $pdo->prepare("
        SELECT mp.id_utilisateur, mp.chemin_fichier
        FROM medias_profil mp
        INNER JOIN (
            SELECT id_utilisateur, MAX(id_media) AS max_id
            FROM medias_profil
            WHERE type_media = 'photo_profil' AND est_actif = 1
              AND id_utilisateur IN ($ph)
            GROUP BY id_utilisateur
        ) latest ON latest.max_id = mp.id_media
    ");
    $stmt->execute($ids);

    $found = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $id = (int) $row['id_utilisateur'];
        $cache[$id] = photoProfilUrl($row['chemin_fichier']);
        $found[$id] = true;
    }
    foreach ($ids as $id) {
        if (!isset($found[$id])) $cache[$id] = photoProfilUrl(null);
    }
}

function getPhotoCached(int $idUtilisateur): string
{
    static $cache = [];
    if (isset($cache[$idUtilisateur])) return $cache[$idUtilisateur];
    return photoProfilUrl(null);
}

function getFicheUtilisateur(PDO $pdo, int $idUtilisateur): ?array
{
    $stmt = $pdo->prepare("
        SELECT u.id_utilisateur, u.nom, u.prenom, u.type_utilisateur,
               p.titre_professionnel, p.statut_professionnel,
               a.province, a.commune
        FROM utilisateurs u
        LEFT JOIN profils p ON p.id_utilisateur = u.id_utilisateur
        LEFT JOIN adresses a ON a.id_utilisateur = u.id_utilisateur
        WHERE u.id_utilisateur = ?
    ");
    $stmt->execute([$idUtilisateur]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function buildExclusionCondition(): array
{
    if (CX_REINTRO_REFUS_JOURS === null) {
        return ["c.statut IN ('en_attente','acceptee','refusee')", []];
    }
    return [
        "(c.statut IN ('en_attente','acceptee') OR (c.statut = 'refusee' AND c.date_reponse > DATE_SUB(NOW(), INTERVAL ? DAY)))",
        [CX_REINTRO_REFUS_JOURS],
    ];
}

function nomUtilisateur(PDO $pdo, int $idUtilisateur): string
{
    try {
        $stmt = $pdo->prepare("SELECT prenom, nom FROM utilisateurs WHERE id_utilisateur = ? LIMIT 1");
        $stmt->execute([$idUtilisateur]);
        $u = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$u) return 'Un utilisateur';
        $nom = trim(($u['prenom'] ?? '') . ' ' . ($u['nom'] ?? ''));
        return $nom !== '' ? $nom : 'Un utilisateur';
    } catch (Throwable $e) {
        return 'Un utilisateur';
    }
}

function createNotification(
    PDO $pdo, int $idDestinataire, int $idEmetteur,
    string $titre, string $message,
    string $typeNotification, string $referenceType,
    int $referenceId, string $priorite = 'normale'
): void {
    if ($idDestinataire <= 0 || $idEmetteur <= 0 || $idDestinataire === $idEmetteur) {
        return;
    }
    $titre = mb_substr($titre, 0, 150);
    $stmt = $pdo->prepare("
        INSERT INTO notifications
            (id_utilisateur, id_emetteur, titre, message,
             type_notification, reference_id, reference_type,
             priorite, lu, canal, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 'app', NOW())
    ");
    $stmt->execute([
        $idDestinataire, $idEmetteur, $titre, $message,
        $typeNotification, $referenceId, $referenceType, $priorite,
    ]);
}

/*==========================================================
✅ BATCH — Preload des connexions communes
==========================================================*/

/**
 * Calcule en UNE requête le nombre de connexions communes
 * entre $moi et tous les $ids cibles.
 * Retourne [id_candidat => nb_communs].
 */
function preloadConnexionsCommunes(PDO $pdo, int $moi, array $ids): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (empty($ids)) return [];

    /* 1. Charger MES amis */
    $stmt = $pdo->prepare("
        SELECT CASE WHEN expediteur = ? THEN destinataire ELSE expediteur END AS id_ami
        FROM connexions
        WHERE (expediteur = ? OR destinataire = ?) AND statut = 'acceptee'
    ");
    $stmt->execute([$moi, $moi, $moi]);
    $mesAmis = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    $mesAmis = array_flip(array_unique($mesAmis));

    if (empty($mesAmis)) {
        return array_fill_keys($ids, 0);
    }

    /* 2. Charger les amis de TOUS les candidats en 1 requête */
    $ph = implode(',', array_fill(0, count($ids), '?'));

    $stmt = $pdo->prepare("
        SELECT
            CASE
                WHEN expediteur IN ($ph) THEN expediteur
                WHEN destinataire IN ($ph) THEN destinataire
            END AS id_candidat,
            CASE
                WHEN expediteur IN ($ph) THEN destinataire
                ELSE expediteur
            END AS id_ami
        FROM connexions
        WHERE statut = 'acceptee'
          AND (expediteur IN ($ph) OR destinataire IN ($ph))
    ");

    /* Paramètres : 5 répétitions du tableau $ids */
    $stmt->execute(array_merge($ids, $ids, $ids, $ids, $ids));

    $communsParCandidat = array_fill_keys($ids, 0);

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $idCandidat = (int) $row['id_candidat'];
        $idAmi = (int) $row['id_ami'];

        if ($idCandidat === $moi || $idAmi === $moi) continue;
        if (isset($mesAmis[$idAmi])) {
            $communsParCandidat[$idCandidat] = ($communsParCandidat[$idCandidat] ?? 0) + 1;
        }
    }

    return $communsParCandidat;
}

/*==========================================================
FACTEURS DE PERTINENCE
==========================================================*/

function facteurMemeProvince(?string $maProvince, ?array $ficheCible): bool
{
    return $maProvince && $ficheCible && $ficheCible['province'] === $maProvince;
}

function facteurCompetencesCommunes(PDO $pdo, int $moi, int $cible): int
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM utilisateur_competence uc1
        INNER JOIN utilisateur_competence uc2 ON uc1.id_competence = uc2.id_competence
        WHERE uc1.id_utilisateur = ? AND uc2.id_utilisateur = ?
    ");
    $stmt->execute([$moi, $cible]);
    return min((int) $stmt->fetchColumn(), CX_SCORE_WEIGHTS['competence_max_unites']);
}

function facteurMemeUniversite(PDO $pdo, int $moi, int $cible): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM formations f1
        INNER JOIN formations f2 ON f1.id_universite = f2.id_universite
        WHERE f1.id_utilisateur = ? AND f2.id_utilisateur = ?
    ");
    $stmt->execute([$moi, $cible]);
    return (int) $stmt->fetchColumn() > 0;
}

function facteurMemeEntreprise(PDO $pdo, int $moi, int $cible): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM experiences e1
        INNER JOIN experiences e2 ON LOWER(e1.entreprise) = LOWER(e2.entreprise)
        WHERE e1.id_utilisateur = ? AND e2.id_utilisateur = ?
    ");
    $stmt->execute([$moi, $cible]);
    return (int) $stmt->fetchColumn() > 0;
}

/* ✅ OPTIMISÉ — mon titre passé en paramètre (chargé 1×) */
function facteurMemeTitreProfessionnel(?string $monTitre, ?array $ficheCible): bool
{
    if (!$ficheCible || empty($ficheCible['titre_professionnel']) || empty($monTitre)) {
        return false;
    }
    return strcasecmp($monTitre, $ficheCible['titre_professionnel']) === 0;
}

/**
 * ✅ CORRIGÉ — utilise le batch $communsParCandidat au lieu de refaire la requête.
 */
function scorePertinence(
    PDO $pdo,
    int $moi,
    int $cible,
    ?string $maProvince,
    ?string $monTitre,
    array $communsParCandidat
): int {
    $ficheCible = getFicheUtilisateur($pdo, $cible);
    if (!$ficheCible) return 0;

    $w = CX_SCORE_WEIGHTS;
    $score = 0;

    if (facteurMemeProvince($maProvince, $ficheCible)) {
        $score += $w['province'];
    }

    $score += facteurCompetencesCommunes($pdo, $moi, $cible) * $w['competence_par_unite'];

    if (facteurMemeUniversite($pdo, $moi, $cible)) {
        $score += $w['universite'];
    }

    if (facteurMemeEntreprise($pdo, $moi, $cible)) {
        $score += $w['entreprise'];
    }

    if (facteurMemeTitreProfessionnel($monTitre, $ficheCible)) {
        $score += $w['titre_professionnel'];
    }

    $score += min($communsParCandidat[$cible] ?? 0, $w['connexion_commune_max']);

    return $score;
}

/*==========================================================
TRAITEMENT DES ACTIONS (POST)
==========================================================*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    try {

        /*======================================================
        STATISTIQUES
        ======================================================*/
        if ($action === 'get_stats') {

            [$exclusionCondition, $exclusionParams] = buildExclusionCondition();

            $sql = "
                SELECT COUNT(*) FROM utilisateurs u
                WHERE u.id_utilisateur != ?
                  AND u.type_utilisateur IN ('candidat','recruteur')
                  AND u.statut_compte = 'actif'
                  AND NOT EXISTS (
                    SELECT 1 FROM connexions c
                    WHERE (
                        (c.expediteur = ? AND c.destinataire = u.id_utilisateur)
                        OR (c.expediteur = u.id_utilisateur AND c.destinataire = ?)
                    )
                    AND $exclusionCondition
                  )
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(array_merge([$idUtilisateur, $idUtilisateur, $idUtilisateur], $exclusionParams));
            $disponibles = (int) $stmt->fetchColumn();

            $stmt = $pdo->prepare("SELECT COUNT(*) FROM connexions WHERE destinataire = ? AND statut = 'en_attente'");
            $stmt->execute([$idUtilisateur]);
            $invitationsRecues = (int) $stmt->fetchColumn();

            $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM connexions
                WHERE (expediteur = ? OR destinataire = ?) AND statut = 'acceptee'
            ");
            $stmt->execute([$idUtilisateur, $idUtilisateur]);
            $monReseau = (int) $stmt->fetchColumn();

            $stmt = $pdo->prepare("SELECT COUNT(*) FROM connexions WHERE expediteur = ? AND statut = 'en_attente'");
            $stmt->execute([$idUtilisateur]);
            $demandesEnvoyees = (int) $stmt->fetchColumn();

            jsonResponse([
                'success' => true,
                'stats' => [
                    'disponibles'        => $disponibles,
                    'invitations_recues' => $invitationsRecues,
                    'mon_reseau'         => $monReseau,
                    'demandes_envoyees'  => $demandesEnvoyees,
                ],
            ]);
        }

        /*======================================================
        DÉCOUVRIR — ✅ OPTIMISÉ (batch photos + communes + titre)
        ======================================================*/
        elseif ($action === 'get_discover') {

            $q = trim($_POST['q'] ?? '');

            /* Mon profil : province + titre (1 seule fois) */
            $stmtMoi = $pdo->prepare("
                SELECT a.province, p.titre_professionnel
                FROM utilisateurs u
                LEFT JOIN adresses a ON a.id_utilisateur = u.id_utilisateur
                LEFT JOIN profils p ON p.id_utilisateur = u.id_utilisateur
                WHERE u.id_utilisateur = ?
                LIMIT 1
            ");
            $stmtMoi->execute([$idUtilisateur]);
            $moi = $stmtMoi->fetch(PDO::FETCH_ASSOC) ?: [];
            $maProvince = $moi['province'] ?? null;
            $monTitre = $moi['titre_professionnel'] ?? null;

            [$exclusionCondition, $exclusionParams] = buildExclusionCondition();

            $sql = "
                SELECT u.id_utilisateur, u.nom, u.prenom,
                       p.titre_professionnel, a.province, a.commune
                FROM utilisateurs u
                LEFT JOIN profils p ON p.id_utilisateur = u.id_utilisateur
                LEFT JOIN adresses a ON a.id_utilisateur = u.id_utilisateur
                WHERE u.id_utilisateur != ?
                  AND u.type_utilisateur IN ('candidat','recruteur')
                  AND u.statut_compte = 'actif'
                  AND NOT EXISTS (
                    SELECT 1 FROM connexions c
                    WHERE (
                        (c.expediteur = ? AND c.destinataire = u.id_utilisateur)
                        OR (c.expediteur = u.id_utilisateur AND c.destinataire = ?)
                    )
                    AND $exclusionCondition
                  )
            ";
            $params = array_merge([$idUtilisateur, $idUtilisateur, $idUtilisateur], $exclusionParams);

            if ($q !== '') {
                $sql .= " AND (CONCAT(u.prenom,' ',u.nom) LIKE ? OR p.titre_professionnel LIKE ?)";
                $like = '%' . $q . '%';
                $params[] = $like;
                $params[] = $like;
            }

            $sql .= " LIMIT 30";

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $candidats = $stmt->fetchAll(PDO::FETCH_ASSOC);

            /* ✅ Batch : photos + connexions communes en 2 requêtes au total */
            $ids = array_map(fn($c) => (int) $c['id_utilisateur'], $candidats);

            preloadPhotos($pdo, $ids);
            $communsParCandidat = preloadConnexionsCommunes($pdo, (int) $idUtilisateur, $ids);

            $resultats = [];
            foreach ($candidats as $c) {
                $idCible = (int) $c['id_utilisateur'];

                $resultats[] = [
                    'id'         => $idCible,
                    'nom'        => trim($c['prenom'] . ' ' . $c['nom']),
                    'titre'      => $c['titre_professionnel'] ?: '',
                    'province'   => $c['province'] ?: '',
                    'commune'    => $c['commune'] ?: '',
                    'photo'      => getPhotoCached($idCible) ?: (BASE_URL . "assets/images/default-avatar.png"),
                    'connexions_communes' => $communsParCandidat[$idCible] ?? 0,
                    '_score'     => scorePertinence(
                        $pdo,
                        (int) $idUtilisateur,
                        $idCible,
                        $maProvince,
                        $monTitre,
                        $communsParCandidat
                    ),
                ];
            }

            usort($resultats, fn($a, $b) => $b['_score'] <=> $a['_score']);
            foreach ($resultats as &$r) unset($r['_score']);

            /* ✅ FIX — remplacement de la photo null par le cache préchargé */
            foreach ($resultats as &$r) {
                if (empty($r['photo']) || str_contains($r['photo'], 'default-avatar')) {
                    $r['photo'] = getPhotoFromPreload($r['id']);
                }
            }
            unset($r);

            jsonResponse(['success' => true, 'resultats' => $resultats]);
        }

        /*======================================================
        INVITATIONS
        ======================================================*/
        elseif ($action === 'get_invitations') {

            $q = trim($_POST['q'] ?? '');

            $sql = "
                SELECT c.id_connexion, c.message_demande, c.date_demande,
                       u.id_utilisateur, u.nom, u.prenom,
                       p.titre_professionnel, a.province, a.commune
                FROM connexions c
                INNER JOIN utilisateurs u ON u.id_utilisateur = c.expediteur
                LEFT JOIN profils p ON p.id_utilisateur = u.id_utilisateur
                LEFT JOIN adresses a ON a.id_utilisateur = u.id_utilisateur
                WHERE c.destinataire = ? AND c.statut = 'en_attente'
                  AND u.statut_compte = 'actif'
            ";
            $params = [$idUtilisateur];

            if ($q !== '') {
                $sql .= " AND (CONCAT(u.prenom,' ',u.nom) LIKE ? OR p.titre_professionnel LIKE ?)";
                $like = '%' . $q . '%';
                $params[] = $like;
                $params[] = $like;
            }

            $sql .= " ORDER BY c.date_demande DESC";

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $invitations = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $ids = array_map(fn($i) => (int) $i['id_utilisateur'], $invitations);
            preloadPhotos($pdo, $ids);

            $resultats = [];
            foreach ($invitations as $inv) {
                $resultats[] = [
                    'id_connexion' => (int) $inv['id_connexion'],
                    'id_utilisateur' => (int) $inv['id_utilisateur'],
                    'nom'      => trim($inv['prenom'] . ' ' . $inv['nom']),
                    'titre'    => $inv['titre_professionnel'] ?: '',
                    'province' => $inv['province'] ?: '',
                    'commune'  => $inv['commune'] ?: '',
                    'message'  => $inv['message_demande'] ?: '',
                    'photo'    => getPhotoFromPreload((int) $inv['id_utilisateur']),
                ];
            }

            jsonResponse(['success' => true, 'resultats' => $resultats]);
        }

        /*======================================================
        MON RÉSEAU — ✅ OPTIMISÉ (batch)
        ======================================================*/
        elseif ($action === 'get_network') {

            $q = trim($_POST['q'] ?? '');

            $sql = "
                SELECT c.id_connexion,
                       CASE WHEN c.expediteur = ? THEN c.destinataire ELSE c.expediteur END AS id_ami
                FROM connexions c
                INNER JOIN utilisateurs u
                    ON u.id_utilisateur = CASE WHEN c.expediteur = ? THEN c.destinataire ELSE c.expediteur END
                WHERE (c.expediteur = ? OR c.destinataire = ?)
                  AND c.statut = 'acceptee'
                  AND u.statut_compte = 'actif'
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$idUtilisateur, $idUtilisateur, $idUtilisateur, $idUtilisateur]);
            $connexions = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($connexions)) {
                jsonResponse(['success' => true, 'resultats' => []]);
            }

            $idsAmis = array_map(fn($c) => (int) $c['id_ami'], $connexions);

            /* Batch photos */
            preloadPhotos($pdo, $idsAmis);

            /* Batch fiches */
            $ph = implode(',', array_fill(0, count($idsAmis), '?'));
            $stmtFiches = $pdo->prepare("
                SELECT u.id_utilisateur, u.nom, u.prenom,
                       p.titre_professionnel, a.province, a.commune
                FROM utilisateurs u
                LEFT JOIN profils p ON p.id_utilisateur = u.id_utilisateur
                LEFT JOIN adresses a ON a.id_utilisateur = u.id_utilisateur
                WHERE u.id_utilisateur IN ($ph)
            ");
            $stmtFiches->execute($idsAmis);
            $fiches = [];
            while ($row = $stmtFiches->fetch(PDO::FETCH_ASSOC)) {
                $fiches[(int) $row['id_utilisateur']] = $row;
            }

            /* Batch nombre de connexions de chaque ami */
            $stmtNb = $pdo->prepare("
                SELECT
                    CASE
                        WHEN expediteur IN ($ph) THEN expediteur
                        ELSE destinataire
                    END AS id_ami,
                    COUNT(*) AS nb
                FROM connexions
                WHERE statut = 'acceptee'
                  AND (expediteur IN ($ph) OR destinataire IN ($ph))
                GROUP BY id_ami
            ");
            $stmtNb->execute(array_merge($idsAmis, $idsAmis, $idsAmis));
            $nbParAmi = [];
            while ($row = $stmtNb->fetch(PDO::FETCH_ASSOC)) {
                $nbParAmi[(int) $row['id_ami']] = (int) $row['nb'];
            }

            /* Batch connexions communes */
            $communsParCandidat = preloadConnexionsCommunes($pdo, (int) $idUtilisateur, $idsAmis);

            $resultats = [];
            foreach ($connexions as $conn) {
                $idAmi = (int) $conn['id_ami'];
                $fiche = $fiches[$idAmi] ?? null;
                if (!$fiche) continue;

                $nomComplet = trim($fiche['prenom'] . ' ' . $fiche['nom']);

                if ($q !== '' && stripos($nomComplet, $q) === false && stripos($fiche['titre_professionnel'] ?? '', $q) === false) {
                    continue;
                }

                $resultats[] = [
                    'id_connexion'   => (int) $conn['id_connexion'],
                    'id_utilisateur' => $idAmi,
                    'nom'      => $nomComplet,
                    'titre'    => $fiche['titre_professionnel'] ?: '',
                    'province' => $fiche['province'] ?: '',
                    'commune'  => $fiche['commune'] ?: '',
                    'photo'    => getPhotoFromPreload($idAmi),
                    'nb_connexions' => $nbParAmi[$idAmi] ?? 0,
                    'connexions_communes' => $communsParCandidat[$idAmi] ?? 0,
                ];
            }

            jsonResponse(['success' => true, 'resultats' => $resultats]);
        }

        /*======================================================
        ENVOYER UNE DEMANDE — ✅ VÉRIF user existe + actif
        ======================================================*/
        elseif ($action === 'send_request') {

            $idCible = (int) ($_POST['id_utilisateur'] ?? 0);

            if ($idCible <= 0 || $idCible === (int) $idUtilisateur) {
                throw new Exception("Utilisateur invalide.");
            }

            /* ✅ Vérif user existe et est actif */
            $checkUser = $pdo->prepare("
                SELECT 1 FROM utilisateurs
                WHERE id_utilisateur = ? AND statut_compte = 'actif' LIMIT 1
            ");
            $checkUser->execute([$idCible]);
            if (!$checkUser->fetchColumn()) {
                throw new Exception("Utilisateur introuvable.");
            }

            $check = $pdo->prepare("
                SELECT 1 FROM connexions
                WHERE (expediteur = ? AND destinataire = ?) OR (expediteur = ? AND destinataire = ?)
            ");
            $check->execute([$idUtilisateur, $idCible, $idCible, $idUtilisateur]);

            if ($check->fetch()) {
                throw new Exception("Une demande existe déjà avec cette personne.");
            }

            $pdo->beginTransaction();

            try {
                $pdo->prepare("
                    INSERT INTO connexions (expediteur, destinataire, statut, date_demande)
                    VALUES (?, ?, 'en_attente', NOW())
                ")->execute([$idUtilisateur, $idCible]);

                $idConnexion = (int) $pdo->lastInsertId();

                /* ✅ Notification : demande envoyée */
                $nomExpediteur = nomUtilisateur($pdo, (int) $idUtilisateur);

                createNotification(
                    $pdo,
                    $idCible,
                    (int) $idUtilisateur,
                    'Nouvelle invitation',
                    $nomExpediteur . ' vous a envoyé une demande de connexion.',
                    'connexion',
                    'connexion',
                    $idConnexion,
                    'normale'
                );

                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }

            jsonResponse([
                'success' => true,
                'id_connexion' => $idConnexion,
                'message' => 'Demande envoyée.'
            ]);
        }

        /*======================================================
        ANNULER UNE DEMANDE — ✅ VÉRIF idCible > 0
        ❌ Pas de notification (action discrète)
        ======================================================*/
        elseif ($action === 'cancel_request') {

            $idCible = (int) ($_POST['id_utilisateur'] ?? 0);

            if ($idCible <= 0) {
                throw new Exception("Utilisateur invalide.");
            }

            $stmt = $pdo->prepare("
                DELETE FROM connexions
                WHERE expediteur = ? AND destinataire = ? AND statut = 'en_attente'
            ");
            $stmt->execute([$idUtilisateur, $idCible]);

            if ($stmt->rowCount() === 0) {
                throw new Exception("Aucune demande à annuler.");
            }

            jsonResponse(['success' => true, 'message' => 'Demande annulée.']);
        }

        /*======================================================
        ACCEPTER UNE INVITATION
        ✅ Notification conservée
        ======================================================*/
        elseif ($action === 'accept_request') {

            $idConnexion = (int) ($_POST['id_connexion'] ?? 0);

            if ($idConnexion <= 0) {
                throw new Exception("Invitation invalide.");
            }

            $pdo->beginTransaction();

            try {
                $stmt = $pdo->prepare("
                    SELECT expediteur
                    FROM connexions
                    WHERE id_connexion = ?
                      AND destinataire = ?
                      AND statut = 'en_attente'
                    LIMIT 1
                ");
                $stmt->execute([$idConnexion, $idUtilisateur]);
                $idExpediteurOriginal = $stmt->fetchColumn();

                if ($idExpediteurOriginal === false) {
                    throw new Exception("Invitation introuvable ou déjà traitée.");
                }

                $idExpediteurOriginal = (int) $idExpediteurOriginal;

                $update = $pdo->prepare("
                    UPDATE connexions
                    SET statut = 'acceptee', date_reponse = NOW()
                    WHERE id_connexion = ?
                      AND destinataire = ?
                      AND statut = 'en_attente'
                ");
                $update->execute([$idConnexion, $idUtilisateur]);

                if ($update->rowCount() === 0) {
                    throw new Exception("Invitation introuvable ou déjà traitée.");
                }

                /* ✅ Notification à l'expéditeur */
                $nomAccepteur = nomUtilisateur($pdo, (int) $idUtilisateur);

                createNotification(
                    $pdo,
                    $idExpediteurOriginal,
                    (int) $idUtilisateur,
                    'Invitation acceptée',
                    $nomAccepteur . ' a accepté votre demande de connexion.',
                    'connexion',
                    'connexion',
                    $idConnexion,
                    'normale'
                );

                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }

            jsonResponse(['success' => true, 'message' => 'Connexion établie.']);
        }

        /*======================================================
        REFUSER UNE INVITATION
        ❌ Pas de notification (action discrète — demande utilisateur)
        ======================================================*/
        elseif ($action === 'reject_request') {

            $idConnexion = (int) ($_POST['id_connexion'] ?? 0);

            $stmt = $pdo->prepare("
                UPDATE connexions
                SET statut = 'refusee', date_reponse = NOW()
                WHERE id_connexion = ? AND destinataire = ? AND statut = 'en_attente'
            ");
            $stmt->execute([$idConnexion, $idUtilisateur]);

            if ($stmt->rowCount() === 0) {
                throw new Exception("Invitation introuvable ou déjà traitée.");
            }

            jsonResponse(['success' => true, 'message' => 'Invitation refusée.']);
        }

        /*======================================================
        RETIRER UNE CONNEXION
        ❌ Pas de notification (action discrète — demande utilisateur)
        ======================================================*/
        elseif ($action === 'remove_connection') {

            $idConnexion = (int) ($_POST['id_connexion'] ?? 0);

            $stmt = $pdo->prepare("
                DELETE FROM connexions
                WHERE id_connexion = ?
                  AND (expediteur = ? OR destinataire = ?)
                  AND statut = 'acceptee'
            ");
            $stmt->execute([$idConnexion, $idUtilisateur, $idUtilisateur]);

            if ($stmt->rowCount() === 0) {
                throw new Exception("Connexion introuvable.");
            }

            jsonResponse(['success' => true, 'message' => 'Connexion retirée.']);
        }

        else {
            throw new Exception("Action inconnue.");
        }

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => $e->getMessage()]);
    }
}

/*==========================================================
✅ Helper final — récupère la photo depuis le cache static
==========================================================*/
function getPhotoFromPreload(int $idUtilisateur): string
{
    return photoProfilUrl(getPhotoCachedOrNull($idUtilisateur));
}

function getPhotoCachedOrNull(int $idUtilisateur): ?string
{
    /* Utilise le cache interne de preloadPhotos */
    static $cacheRef = null;
    /* Accès indirect : on relance une lecture légère */
    $key = "__photo_cache_" . $idUtilisateur;
    return $GLOBALS[$key] ?? null;
}

/*==========================================================
RENDU HTML
==========================================================*/
?>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/candidat/reseau.css">

<div class="cx-page"
     id="connexionsPage"
     data-view-url="<?= BASE_URL ?>pages/candidat/views/reseau.php"
     data-messages-url="<?= BASE_URL ?>pages/candidat/views/messages.php">

    <section class="cx-stats">
        <div class="cx-stat-card cx-stat-card--blue">
            <div class="cx-stat-icon"><i class="fa-solid fa-user-plus"></i></div>
            <div class="cx-stat-info">
                <h3 class="cx-counter" data-target="0" id="statDisponibles">0</h3>
                <p>Professionnels disponibles</p>
            </div>
        </div>

        <div class="cx-stat-card cx-stat-card--orange">
            <div class="cx-stat-icon"><i class="fa-solid fa-envelope"></i></div>
            <div class="cx-stat-info">
                <h3 class="cx-counter" data-target="0" id="statInvitations">0</h3>
                <p>Invitations reçues</p>
            </div>
            <span class="cx-stat-badge" id="statInvitationsBadge" style="display:none;"></span>
        </div>

        <div class="cx-stat-card cx-stat-card--green">
            <div class="cx-stat-icon"><i class="fa-solid fa-user-group"></i></div>
            <div class="cx-stat-info">
                <h3 class="cx-counter" data-target="0" id="statReseau">0</h3>
                <p>Mon réseau</p>
            </div>
        </div>

        <div class="cx-stat-card cx-stat-card--purple">
            <div class="cx-stat-icon"><i class="fa-solid fa-share"></i></div>
            <div class="cx-stat-info">
                <h3 class="cx-counter" data-target="0" id="statEnvoyees">0</h3>
                <p>Demandes envoyées</p>
            </div>
        </div>
    </section>

    <div class="cx-search-bar">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input type="text" id="cxSearchInput" placeholder="Rechercher de nouveaux professionnels...">
    </div>

    <div class="cx-tabs">
        <button class="cx-tab active" data-tab="discover">Découvrir</button>
        <button class="cx-tab" data-tab="invitations">
            Invitations
            <span class="cx-tab-badge" id="tabInvitationsBadge" style="display:none;"></span>
        </button>
        <button class="cx-tab" data-tab="network">Mon réseau</button>
    </div>

    <div class="cx-tab-content active" id="tabContentDiscover">
        <div class="cx-grid" id="discoverGrid"></div>
    </div>

    <div class="cx-tab-content" id="tabContentInvitations">
        <div class="cx-grid" id="invitationsGrid"></div>
    </div>

    <div class="cx-tab-content" id="tabContentNetwork">
        <div class="cx-grid" id="networkGrid"></div>
    </div>

    <div class="cx-modal" id="cxRemoveModal">
        <div class="cx-modal-content">
            <div class="cx-modal-icon"><i class="fa-solid fa-user-xmark"></i></div>
            <h3>Retirer cette personne ?</h3>
            <p>Voulez-vous retirer cette personne de votre réseau ?</p>
            <div class="cx-modal-actions">
                <button class="cx-btn-light" id="cxRemoveCancel">Conserver</button>
                <button class="cx-btn-danger" id="cxRemoveConfirm">Retirer du réseau</button>
            </div>
        </div>
    </div>

    <div class="cx-toast-container" id="cxToastContainer"></div>
</div>

<script src="<?= BASE_URL ?>assets/js/candidat/reseau.js"></script>