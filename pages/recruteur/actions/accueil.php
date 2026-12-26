<?php

declare(strict_types=1);

require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['recruteur']);
$pdo  = Database::connect();

$idUtilisateur = (int) ($user['id_utilisateur'] ?? $user['id'] ?? 0);

if ($idUtilisateur <= 0) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Utilisateur introuvable.'], JSON_UNESCAPED_UNICODE);
    exit;
}

/*==========================================================
CONFIGURATION
==========================================================*/

const RC_FEED_PATTERN = [
    ['type' => 'candidats',   'count' => 4],
    ['type' => 'publication', 'count' => 1],
    ['type' => 'offre',       'count' => 1],
    ['type' => 'candidature', 'count' => 1],
    ['type' => 'publication', 'count' => 1],
];

const RC_FEED_BATCH_SIZE = 5;

const RC_IMAGE_EXTENSIONS    = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
const RC_VIDEO_EXTENSIONS    = ['mp4', 'webm', 'mov', 'm4v', 'ogv'];
const RC_DOCUMENT_EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt'];

const RC_MAX_FILE_SIZE  = 15728640;
const RC_MAX_VIDEO_SIZE = 52428800;

$GLOBALS['__rc_photo_cache'] = [];

/*==========================================================
HELPERS
==========================================================*/

function jsonResponse(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function rcPhotoUrl(?string $chemin): string
{
    if (empty($chemin)) return rtrim(BASE_URL, '/') . '/assets/images/default-avatar.png';
    return rtrim(BASE_URL, '/') . '/' . ltrim($chemin, '/');
}

function rcLogoUrl(?string $logo): string
{
    if (empty($logo)) return rtrim(BASE_URL, '/') . '/assets/images/default-company.png';
    if (str_contains($logo, '/') || str_contains($logo, '\\')) {
        return rtrim(BASE_URL, '/') . '/' . ltrim($logo, '/');
    }
    return rtrim(BASE_URL, '/') . '/uploads/entreprises/' . ltrim($logo, '/');
}

function rcGetPhoto(PDO $pdo, int $idUtilisateur): string
{
    if (isset($GLOBALS['__rc_photo_cache'][$idUtilisateur])) {
        return $GLOBALS['__rc_photo_cache'][$idUtilisateur];
    }

    try {
        $stmt = $pdo->prepare("
            SELECT chemin_fichier FROM medias_profil
            WHERE id_utilisateur = ? AND type_media = 'photo_profil' AND est_actif = 1
            ORDER BY id_media DESC LIMIT 1
        ");
        $stmt->execute([$idUtilisateur]);
        $photo = $stmt->fetchColumn();
        $url = rcPhotoUrl($photo !== false ? (string) $photo : null);
    } catch (Throwable $e) {
        $url = rcPhotoUrl(null);
    }

    $GLOBALS['__rc_photo_cache'][$idUtilisateur] = $url;
    return $url;
}

function rcPreloadPhotos(PDO $pdo, array $ids): void
{
    if (empty($ids)) return;
    $ids = array_values(array_unique(array_map('intval', $ids)));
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
        $GLOBALS['__rc_photo_cache'][$id] = rcPhotoUrl($row['chemin_fichier']);
        $found[$id] = true;
    }
    foreach ($ids as $id) {
        if (!isset($found[$id])) $GLOBALS['__rc_photo_cache'][$id] = rcPhotoUrl(null);
    }
}

function timeAgoFr(string $datetime): string
{
    $ts = strtotime($datetime);
    if (!$ts) return '';

    $diff = time() - $ts;
    if ($diff < 0) return "À l'instant";
    if ($diff < 60) return "À l'instant";
    if ($diff < 3600) return "Il y a " . floor($diff / 60) . " min";
    if ($diff < 86400) return "Il y a " . floor($diff / 3600) . " h";
    if ($diff < 7 * 86400) return "Il y a " . floor($diff / 86400) . " j";

    return date('d/m/Y', $ts);
}

function getIdEntreprise(PDO $pdo, int $idUtilisateur): ?int
{
    $stmt = $pdo->prepare("SELECT id_entreprise FROM entreprises WHERE id_utilisateur = ? LIMIT 1");
    $stmt->execute([$idUtilisateur]);
    $id = $stmt->fetchColumn();
    return $id !== false ? (int) $id : null;
}

function getCompetencesRecherchees(PDO $pdo, int $idEntreprise): array
{
    $stmt = $pdo->prepare("
        SELECT DISTINCT oc.id_competence
        FROM offre_competences oc
        INNER JOIN postes_offre po ON po.id_poste = oc.id_poste
        INNER JOIN offres_emploi o  ON o.id_offre = po.id_offre
        WHERE o.id_entreprise = ? AND o.statut = 'active'
    ");
    $stmt->execute([$idEntreprise]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function publicationAccessible(PDO $pdo, int $idPublication): bool
{
    $stmt = $pdo->prepare("
        SELECT 1 FROM publications
        WHERE id_publication = ? AND statut = 'actif'
          AND (visibilite = 'public' OR visibilite = 'connexions')
        LIMIT 1
    ");
    $stmt->execute([$idPublication]);
    return (bool) $stmt->fetchColumn();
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

function getPublicationAuthorId(PDO $pdo, int $idPublication): ?int
{
    $stmt = $pdo->prepare("SELECT id_utilisateur FROM publications WHERE id_publication = ? AND statut = 'actif' LIMIT 1");
    $stmt->execute([$idPublication]);
    $id = $stmt->fetchColumn();
    return $id !== false ? (int) $id : null;
}

function createNotification(
    PDO $pdo, int $idDestinataire, int $idEmetteur,
    string $titre, string $message,
    string $typeNotification, string $referenceType,
    int $referenceId, string $priorite = 'normale'
): void {
    if ($idDestinataire <= 0 || $idEmetteur <= 0 || $idDestinataire === $idEmetteur) return;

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
PUBLICATIONS — BATCH
==========================================================*/

function buildPublicationItems(PDO $pdo, array $publications, int $idUtilisateur): array
{
    if (empty($publications)) return [];

    $idsPub = array_map(fn($p) => (int) $p['id_publication'], $publications);
    $idsAuteurs = array_map(fn($p) => (int) $p['id_utilisateur'], $publications);

    $ph = implode(',', array_fill(0, count($idsPub), '?'));

    rcPreloadPhotos($pdo, $idsAuteurs);

    /* Médias */
    $stmt = $pdo->prepare("
        SELECT id_publication, id_media, chemin_fichier, type_media
        FROM medias WHERE id_publication IN ($ph)
        ORDER BY id_publication ASC, id_media ASC
    ");
    $stmt->execute($idsPub);

    $mediasParPub = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $idPub = (int) $row['id_publication'];
        $mediasParPub[$idPub][] = [
            'id_media' => (int) $row['id_media'],
            'url'      => rtrim(BASE_URL, '/') . '/' . ltrim($row['chemin_fichier'], '/'),
            'type'     => strtolower((string) $row['type_media']),
        ];
    }

    /* Compteurs */
    $stmt = $pdo->prepare("
        SELECT p.id_publication,
            (SELECT COUNT(*) FROM reactions r WHERE r.id_publication = p.id_publication) AS nb_reactions,
            (SELECT COUNT(*) FROM commentaires c WHERE c.id_publication = p.id_publication AND c.statut = 'actif') AS nb_commentaires,
            (SELECT COUNT(*) FROM partages pa WHERE pa.id_publication = p.id_publication) AS nb_partages
        FROM publications p WHERE p.id_publication IN ($ph)
    ");
    $stmt->execute($idsPub);

    $compteurs = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $compteurs[(int) $row['id_publication']] = [
            'nb_reactions'    => (int) $row['nb_reactions'],
            'nb_commentaires' => (int) $row['nb_commentaires'],
            'nb_partages'     => (int) $row['nb_partages'],
        ];
    }

    /* Ma réaction */
    $stmt = $pdo->prepare("
        SELECT id_publication, type_reaction FROM reactions
        WHERE id_publication IN ($ph) AND id_utilisateur = ?
    ");
    $stmt->execute(array_merge($idsPub, [$idUtilisateur]));

    $maReaction = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $maReaction[(int) $row['id_publication']] = $row['type_reaction'];
    }

    /* Mes partages */
    $stmt = $pdo->prepare("
        SELECT id_publication FROM partages
        WHERE id_publication IN ($ph) AND id_utilisateur = ?
    ");
    $stmt->execute(array_merge($idsPub, [$idUtilisateur]));
    $mesPartages = array_flip(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));

    /* ➕ CHARGEMENT DES TAGS EN BATCH */
    $stmt = $pdo->prepare("
        SELECT pt.id_publication, t.id_tag, t.nom_tag, t.slug
        FROM publication_tags pt
        INNER JOIN tags t ON t.id_tag = pt.id_tag
        WHERE pt.id_publication IN ($ph)
        ORDER BY t.nom_tag ASC
    ");
    $stmt->execute($idsPub);

    $tagsParPub = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $idPub = (int) $row['id_publication'];
        $tagsParPub[$idPub][] = [
            'id_tag'  => (int) $row['id_tag'],
            'nom_tag' => $row['nom_tag'],
            'slug'    => $row['slug'],
        ];
    }

    /* Assemblage */
    $result = [];
    foreach ($publications as $p) {
        $idPublication = (int) $p['id_publication'];
        $idAuteur = (int) $p['id_utilisateur'];

        $result[] = [
            'kind' => 'publication',
            'id_publication' => $idPublication,
            'auteur' => [
                'id'    => $idAuteur,
                'nom'   => trim(($p['prenom'] ?? '') . ' ' . ($p['nom'] ?? '')) ?: 'Utilisateur',
                'titre' => $p['titre_professionnel'] ?? '',
                'photo' => rcGetPhoto($pdo, $idAuteur),
            ],
            'contenu'          => $p['contenu'] ?? '',
            'type_publication' => $p['type_publication'] ?? '',
            'medias'           => $mediasParPub[$idPublication] ?? [],
            'temps_ecoule'     => timeAgoFr((string) $p['created_at']),

            /* ➕ NOUVEAU */
            'tags' => $tagsParPub[$idPublication] ?? [],

            'nb_reactions'     => $compteurs[$idPublication]['nb_reactions']    ?? 0,
            'nb_commentaires'  => $compteurs[$idPublication]['nb_commentaires'] ?? 0,
            'nb_partages'      => $compteurs[$idPublication]['nb_partages']     ?? 0,
            'ma_reaction'      => $maReaction[$idPublication] ?? null,
            'deja_partage'     => isset($mesPartages[$idPublication]),
        ];
    }

    return $result;
}

/*==========================================================
ROUTEUR
==========================================================*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Méthode non autorisée.'], 405);
}

$action = trim((string) ($_POST['action'] ?? ''));
$idEntreprise = getIdEntreprise($pdo, $idUtilisateur);

try {

    /*======================================================
    INTRODUCTION
    ======================================================*/
    if ($action === 'get_intro') {

        $entrepriseNom = null;
        if ($idEntreprise !== null) {
            $stmt = $pdo->prepare("SELECT nom FROM entreprises WHERE id_entreprise = ? LIMIT 1");
            $stmt->execute([$idEntreprise]);
            $entrepriseNom = $stmt->fetchColumn() ?: null;
        }

        jsonResponse([
            'success'        => true,
            'prenom'         => $user['prenom'] ?? '',
            'entreprise_nom' => $entrepriseNom,
            'a_entreprise'   => $idEntreprise !== null,
        ]);
    }

    /*======================================================
    FIL
    ======================================================*/
    elseif ($action === 'get_feed') {

        $candidatOffset    = max(0, (int) ($_POST['candidat_offset'] ?? 0));
        $publicationOffset = max(0, (int) ($_POST['publication_offset'] ?? 0));
        $offreOffset       = max(0, (int) ($_POST['offre_offset'] ?? 0));
        $candidatureOffset = max(0, (int) ($_POST['candidature_offset'] ?? 0));
        $patternIndex      = max(0, (int) ($_POST['pattern_index'] ?? 0));

        /* ➕ Filtre par tag (optionnel) */
        $filterTag = trim((string) ($_POST['filter_tag'] ?? ''));

        $items = [];
        $blocsAConsommer = RC_FEED_BATCH_SIZE;
        $safety = 0;
        $hasMoreData = false;

        while ($blocsAConsommer > 0 && $safety < 30) {

            $safety++;
            $bloc = RC_FEED_PATTERN[$patternIndex % count(RC_FEED_PATTERN)];
            $patternIndex++;

            /* -----------------------------------------------
               CANDIDATS
            ---------------------------------------------- */
            if ($bloc['type'] === 'candidats') {

                $competencesRecherchees = $idEntreprise !== null
                    ? getCompetencesRecherchees($pdo, $idEntreprise)
                    : [];

                if (!empty($competencesRecherchees)) {

                    $ph = implode(',', array_fill(0, count($competencesRecherchees), '?'));

                    $sql = "
                        SELECT u.id_utilisateur, u.nom, u.prenom,
                               p.titre_professionnel, a.commune, a.province,
                               COUNT(DISTINCT uc.id_competence) AS nb_match
                        FROM utilisateurs u
                        LEFT JOIN profils p  ON p.id_utilisateur = u.id_utilisateur
                        LEFT JOIN adresses a ON a.id_utilisateur = u.id_utilisateur
                        INNER JOIN utilisateur_competence uc
                            ON uc.id_utilisateur = u.id_utilisateur
                           AND uc.id_competence IN ($ph)
                        WHERE u.type_utilisateur = 'candidat' AND u.statut_compte = 'actif'
                        GROUP BY u.id_utilisateur, u.nom, u.prenom,
                                 p.titre_professionnel, a.commune, a.province
                        ORDER BY nb_match DESC, u.id_utilisateur DESC
                        LIMIT ? OFFSET ?
                    ";

                    $stmt = $pdo->prepare($sql);
                    $pos = 1;
                    foreach ($competencesRecherchees as $idC) {
                        $stmt->bindValue($pos++, (int) $idC, PDO::PARAM_INT);
                    }
                    $stmt->bindValue($pos++, (int) $bloc['count'], PDO::PARAM_INT);
                    $stmt->bindValue($pos,   $candidatOffset, PDO::PARAM_INT);
                    $stmt->execute();
                    $candidats = $stmt->fetchAll(PDO::FETCH_ASSOC);

                } else {

                    $stmt = $pdo->prepare("
                        SELECT u.id_utilisateur, u.nom, u.prenom,
                               p.titre_professionnel, a.commune, a.province,
                               0 AS nb_match
                        FROM utilisateurs u
                        LEFT JOIN profils p  ON p.id_utilisateur = u.id_utilisateur
                        LEFT JOIN adresses a ON a.id_utilisateur = u.id_utilisateur
                        WHERE u.type_utilisateur = 'candidat' AND u.statut_compte = 'actif'
                        ORDER BY u.id_utilisateur DESC LIMIT ? OFFSET ?
                    ");
                    $stmt->bindValue(1, (int) $bloc['count'], PDO::PARAM_INT);
                    $stmt->bindValue(2, $candidatOffset, PDO::PARAM_INT);
                    $stmt->execute();
                    $candidats = $stmt->fetchAll(PDO::FETCH_ASSOC);
                }

                if (!empty($candidats)) {

                    $totalRecherchees = max(count($competencesRecherchees), 1);
                    $ids = array_map(fn($c) => (int) $c['id_utilisateur'], $candidats);
                    rcPreloadPhotos($pdo, $ids);

                    $candidatsFormates = [];
                    foreach ($candidats as $c) {
                        $idCand = (int) $c['id_utilisateur'];

                        $stmtComp = $pdo->prepare("
                            SELECT c2.nom_competence
                            FROM utilisateur_competence uc
                            INNER JOIN competences c2 ON c2.id_competence = uc.id_competence
                            WHERE uc.id_utilisateur = ?
                            ORDER BY c2.nom_competence ASC LIMIT 5
                        ");
                        $stmtComp->execute([$idCand]);
                        $competences = $stmtComp->fetchAll(PDO::FETCH_COLUMN);

                        $nbMatch = (int) $c['nb_match'];
                        $bonneCorrespondance = ($nbMatch / $totalRecherchees) >= 0.5;

                        $lieu = trim(
                            ($c['commune'] ?? '') .
                            (!empty($c['commune']) && !empty($c['province']) ? ', ' : '') .
                            ($c['province'] ?? '')
                        );

                        $candidatsFormates[] = [
                            'id'    => $idCand,
                            'nom'   => trim(($c['prenom'] ?? '') . ' ' . ($c['nom'] ?? '')),
                            'titre' => $c['titre_professionnel'] ?: '',
                            'lieu'  => $lieu,
                            'photo' => rcGetPhoto($pdo, $idCand),
                            'competences' => $competences,
                            'bonne_correspondance' => $bonneCorrespondance,
                        ];
                    }

                    $items[] = ['kind' => 'candidats', 'candidats' => $candidatsFormates];
                    $candidatOffset += count($candidats);
                    $blocsAConsommer--;
                    $hasMoreData = true;
                }
            }

            /* -----------------------------------------------
               PUBLICATION — BATCH
            ---------------------------------------------- */
            elseif ($bloc['type'] === 'publication') {

                $sql = "
                    SELECT p.*, u.nom, u.prenom, pr.titre_professionnel
                    FROM publications p
                    INNER JOIN utilisateurs u ON u.id_utilisateur = p.id_utilisateur
                    LEFT JOIN profils pr      ON pr.id_utilisateur = u.id_utilisateur
                    WHERE p.statut = 'actif'
                      AND (p.visibilite = 'public' OR p.visibilite = 'connexions')
                ";

                $params = [];

                if ($filterTag !== '') {
                    $sql .= " AND EXISTS (
                        SELECT 1 FROM publication_tags pt
                        INNER JOIN tags t ON t.id_tag = pt.id_tag
                        WHERE pt.id_publication = p.id_publication
                          AND t.slug = ?
                    )";
                    $params[] = $filterTag;
                }

                $sql .= " ORDER BY p.created_at DESC LIMIT ? OFFSET ?";
                $params[] = (int) $bloc['count'];
                $params[] = $publicationOffset;

                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $publications = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if (!empty($publications)) {
                    foreach (buildPublicationItems($pdo, $publications, $idUtilisateur) as $item) {
                        $items[] = $item;
                        $blocsAConsommer--;
                    }
                    $hasMoreData = true;
                }

                $publicationOffset += count($publications);
            }

            /* -----------------------------------------------
               OFFRE
            ---------------------------------------------- */
            elseif ($bloc['type'] === 'offre' && $idEntreprise !== null) {

                $stmt = $pdo->prepare("
                    SELECT o.id_offre, o.titre, o.description, o.lieu, o.type_contrat, o.date_publication,
                           (SELECT COUNT(*) FROM candidatures c WHERE c.id_offre = o.id_offre) AS nb_candidatures
                    FROM offres_emploi o
                    WHERE o.id_entreprise = ?
                    ORDER BY o.date_publication DESC LIMIT 1 OFFSET ?
                ");
                $stmt->bindValue(1, $idEntreprise, PDO::PARAM_INT);
                $stmt->bindValue(2, $offreOffset, PDO::PARAM_INT);
                $stmt->execute();
                $offre = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($offre) {
                    $items[] = [
                        'kind' => 'offre',
                        'id_offre' => (int) $offre['id_offre'],
                        'titre' => $offre['titre'],
                        'lieu' => $offre['lieu'],
                        'type_contrat' => $offre['type_contrat'],
                        'description' => mb_strimwidth((string) $offre['description'], 0, 200, '…'),
                        'nb_candidatures' => (int) $offre['nb_candidatures'],
                        'temps_ecoule' => timeAgoFr((string) $offre['date_publication']),
                    ];
                    $offreOffset++;
                    $blocsAConsommer--;
                    $hasMoreData = true;
                }
            }

            /* -----------------------------------------------
               CANDIDATURE
            ---------------------------------------------- */
            elseif ($bloc['type'] === 'candidature' && $idEntreprise !== null) {

                $stmt = $pdo->prepare("
                    SELECT c.id_candidature, c.date_candidature, c.statut, o.titre, u.nom, u.prenom
                    FROM candidatures c
                    INNER JOIN offres_emploi o ON o.id_offre = c.id_offre
                    INNER JOIN utilisateurs u   ON u.id_utilisateur = c.id_utilisateur
                    WHERE o.id_entreprise = ?
                    ORDER BY c.date_candidature DESC LIMIT 1 OFFSET ?
                ");
                $stmt->bindValue(1, $idEntreprise, PDO::PARAM_INT);
                $stmt->bindValue(2, $candidatureOffset, PDO::PARAM_INT);
                $stmt->execute();
                $candidature = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($candidature) {
                    $items[] = [
                        'kind' => 'candidature',
                        'id_candidature' => (int) $candidature['id_candidature'],
                        'candidat' => trim(($candidature['prenom'] ?? '') . ' ' . ($candidature['nom'] ?? '')),
                        'offre' => $candidature['titre'],
                        'statut' => $candidature['statut'],
                        'temps_ecoule' => timeAgoFr((string) $candidature['date_candidature']),
                    ];
                    $candidatureOffset++;
                    $blocsAConsommer--;
                    $hasMoreData = true;
                }
            }
        }

        $hasMore = !empty($items) && $hasMoreData;

        jsonResponse([
            'success' => true,
            'items' => $items,
            'next_state' => [
                'candidat_offset'    => $candidatOffset,
                'publication_offset' => $publicationOffset,
                'offre_offset'       => $offreOffset,
                'candidature_offset' => $candidatureOffset,
                'pattern_index'      => $patternIndex,
                'filter_tag'         => $filterTag, /* ➕ */
            ],
            'has_more' => $hasMore,
        ]);
    }

    /*======================================================
    SIDEBAR
    ======================================================*/
    elseif ($action === 'get_sidebar') {

        /*--------------------------------------------------
        | À FAIRE
        --------------------------------------------------*/
        $aFaire = [];

        if ($idEntreprise !== null) {

            /* Candidatures en attente */
            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM candidatures c
                INNER JOIN offres_emploi o ON o.id_offre = c.id_offre
                WHERE o.id_entreprise = ?
                  AND c.statut = 'en_attente'
                  AND c.archive = 0
            ");
            $stmt->execute([$idEntreprise]);
            $enAttente = (int) $stmt->fetchColumn();

            if ($enAttente > 0) {
                $aFaire[] = [
                    'label' => $enAttente . ' candidature' . ($enAttente > 1 ? 's' : '') . ' en attente',
                    'route' => 'candidatures',
                ];
            }

            /* Offre proche expiration */
            $stmt = $pdo->prepare("
                SELECT titre FROM offres_emploi
                WHERE id_entreprise = ?
                  AND statut = 'active'
                  AND date_limite BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 2 DAY)
                ORDER BY date_limite ASC LIMIT 1
            ");
            $stmt->execute([$idEntreprise]);
            $offreExpire = $stmt->fetchColumn();

            if ($offreExpire) {
                $aFaire[] = [
                    'label' => 'Votre offre « ' . $offreExpire . ' » arrive bientôt à expiration',
                    'route' => 'offres',
                ];
            }

            /* Vérification entreprise */
            $stmt = $pdo->prepare("
                SELECT statut_verification FROM entreprises
                WHERE id_entreprise = ? LIMIT 1
            ");
            $stmt->execute([$idEntreprise]);
            $statutVerif = $stmt->fetchColumn();

            if (in_array($statutVerif, ['non_verifie', 'rejete'], true)) {
                $label = $statutVerif === 'rejete'
                    ? 'La vérification de votre entreprise a été rejetée'
                    : 'Votre entreprise est en attente de vérification';

                $aFaire[] = ['label' => $label, 'route' => 'entreprise'];
            }

        } else {
            $aFaire[] = [
                'label' => 'Configurez votre entreprise pour commencer',
                'route' => 'entreprise',
            ];
        }

        /*--------------------------------------------------
        | ACTIVITÉ RÉCENTE
        --------------------------------------------------*/
        $evenements = [];

        if ($idEntreprise !== null) {

            /* Nouvelles candidatures */
            $stmt = $pdo->prepare("
                SELECT c.date_candidature AS date_event, o.titre, u.nom, u.prenom
                FROM candidatures c
                INNER JOIN offres_emploi o ON o.id_offre = c.id_offre
                INNER JOIN utilisateurs u   ON u.id_utilisateur = c.id_utilisateur
                WHERE o.id_entreprise = ?
                ORDER BY c.date_candidature DESC LIMIT 5
            ");
            $stmt->execute([$idEntreprise]);

            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $evenements[] = [
                    'texte' => trim(($r['prenom'] ?? '') . ' ' . ($r['nom'] ?? '')) . ' a postulé à ' . $r['titre'],
                    'date'  => $r['date_event'],
                ];
            }

            /* Nouvelles offres */
            $stmt = $pdo->prepare("
                SELECT date_publication AS date_event, titre
                FROM offres_emploi
                WHERE id_entreprise = ?
                ORDER BY date_publication DESC LIMIT 5
            ");
            $stmt->execute([$idEntreprise]);

            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $evenements[] = [
                    'texte' => 'Offre publiée : ' . $r['titre'],
                    'date'  => $r['date_event'],
                ];
            }

            /* Changements statut */
            $stmt = $pdo->prepare("
                SELECT h.created_at AS date_event, u.nom, u.prenom, h.statut
                FROM historique_statuts_candidatures h
                INNER JOIN candidatures c   ON c.id_candidature = h.id_candidature
                INNER JOIN offres_emploi o  ON o.id_offre = c.id_offre
                INNER JOIN utilisateurs u   ON u.id_utilisateur = c.id_utilisateur
                WHERE o.id_entreprise = ?
                ORDER BY h.created_at DESC LIMIT 5
            ");
            $stmt->execute([$idEntreprise]);

            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $evenements[] = [
                    'texte' => 'Candidature de ' . trim(($r['prenom'] ?? '') . ' ' . ($r['nom'] ?? '')) . ' mise à jour',
                    'date'  => $r['date_event'],
                ];
            }

            /* Trier et formater */
            usort($evenements, function (array $a, array $b): int {
                return strtotime((string) $b['date']) <=> strtotime((string) $a['date']);
            });

            $evenements = array_slice($evenements, 0, 5);

            foreach ($evenements as &$ev) {
                $ev['temps'] = timeAgoFr((string) $ev['date']);
                unset($ev['date']);
            }
            unset($ev);
        }

        /*--------------------------------------------------
        | MON ENTREPRISE
        --------------------------------------------------*/
        $entreprise = null;

        if ($idEntreprise !== null) {
            $stmt = $pdo->prepare("
                SELECT nom, logo, statut_verification
                FROM entreprises WHERE id_entreprise = ? LIMIT 1
            ");
            $stmt->execute([$idEntreprise]);
            $e = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($e) {
                $entreprise = [
                    'nom'    => $e['nom'],
                    'logo'   => rcLogoUrl($e['logo']),
                    'statut' => $e['statut_verification'],
                ];
            }
        }

        /*--------------------------------------------------
        | CONSEIL
        --------------------------------------------------*/
        $conseil = "Complétez votre profil recruteur pour renforcer la confiance des candidats.";

        if ($idEntreprise !== null) {

            $stmt = $pdo->prepare("SELECT COUNT(*) FROM offres_emploi WHERE id_entreprise = ?");
            $stmt->execute([$idEntreprise]);
            $nbOffres = (int) $stmt->fetchColumn();

            if ($nbOffres === 0) {
                $conseil = "Publiez votre première offre pour commencer à recevoir des candidatures.";

            } elseif (!empty($aFaire) && str_contains(mb_strtolower((string) $aFaire[0]['label']), 'attente')) {
                $conseil = "Vous avez des candidatures à examiner aujourd'hui.";

            } elseif ($entreprise && $entreprise['statut'] !== 'verifie') {
                $conseil = "Complétez les informations de votre entreprise pour renforcer la confiance des candidats.";

            } else {
                $conseil = "Une offre contenant des compétences précises permet de mieux identifier les candidats correspondants.";
            }
        }

        /*--------------------------------------------------
        | RÉPONSE
        --------------------------------------------------*/
        jsonResponse([
            'success'    => true,
            'a_faire'    => $aFaire,
            'activite'   => $evenements,
            'entreprise' => $entreprise,
            'conseil'    => $conseil,
        ]);
    }

    /*======================================================
    RÉACTION
    ======================================================*/
    elseif ($action === 'toggle_reaction') {

        $idPublication = (int) ($_POST['id_publication'] ?? 0);
        if ($idPublication <= 0) throw new RuntimeException("Publication invalide.");
        if (!publicationAccessible($pdo, $idPublication)) throw new RuntimeException("Cette publication n'est pas accessible.");

        $stmt = $pdo->prepare("SELECT id_reaction FROM reactions WHERE id_publication = ? AND id_utilisateur = ? LIMIT 1");
        $stmt->execute([$idPublication, $idUtilisateur]);
        $existant = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existant) {
            $pdo->prepare("DELETE FROM reactions WHERE id_reaction = ?")->execute([$existant['id_reaction']]);
            $maReaction = null;
        } else {
            $pdo->beginTransaction();
            try {
                $pdo->prepare("INSERT INTO reactions (id_publication, id_utilisateur, type_reaction) VALUES (?, ?, 'like')")
                    ->execute([$idPublication, $idUtilisateur]);

                $idAuteur = getPublicationAuthorId($pdo, $idPublication);
                if ($idAuteur !== null && $idAuteur !== $idUtilisateur) {
                    createNotification(
                        $pdo, $idAuteur, $idUtilisateur,
                        'Nouvelle réaction sur votre publication',
                        nomUtilisateur($pdo, $idUtilisateur) . ' a réagi à votre publication.',
                        'reaction', 'publication', $idPublication, 'basse'
                    );
                }
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
            $maReaction = 'like';
        }

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM reactions WHERE id_publication = ?");
        $stmt->execute([$idPublication]);
        $nbReactions = (int) $stmt->fetchColumn();

        jsonResponse(['success' => true, 'nb_reactions' => $nbReactions, 'ma_reaction' => $maReaction]);
    }

    /*======================================================
    RÉCUPÉRER COMMENTAIRES (enrichi)
    ======================================================*/
    elseif ($action === 'get_comments') {

        $idPublication = (int) ($_POST['id_publication'] ?? 0);
        if ($idPublication <= 0) throw new RuntimeException("Publication invalide.");
        if (!publicationAccessible($pdo, $idPublication)) throw new RuntimeException("Cette publication n'est pas accessible.");

        $stmt = $pdo->prepare("
            SELECT c.id_commentaire, c.contenu, c.created_at,
                   u.id_utilisateur, u.nom, u.prenom
            FROM commentaires c
            INNER JOIN utilisateurs u ON u.id_utilisateur = c.id_utilisateur
            WHERE c.id_publication = ? AND c.statut = 'actif'
            ORDER BY c.created_at ASC
        ");
        $stmt->execute([$idPublication]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($rows)) {
            rcPreloadPhotos($pdo, array_map(fn($r) => (int) $r['id_utilisateur'], $rows));
        }

        $commentaires = [];
        foreach ($rows as $row) {
            $idCom = (int) $row['id_utilisateur'];
            $commentaires[] = [
                'id_commentaire' => (int) $row['id_commentaire'],
                'id_utilisateur' => $idCom,
                'auteur' => trim(($row['prenom'] ?? '') . ' ' . ($row['nom'] ?? '')),
                'photo'  => rcGetPhoto($pdo, $idCom),
                'contenu' => $row['contenu'],
                'temps'  => timeAgoFr((string) $row['created_at']),
                'est_moi' => $idCom === $idUtilisateur,
            ];
        }

        jsonResponse(['success' => true, 'commentaires' => $commentaires]);
    }

    /*======================================================
    AJOUTER COMMENTAIRE
    ======================================================*/
    elseif ($action === 'add_comment') {

        $idPublication = (int) ($_POST['id_publication'] ?? 0);
        $contenu = trim((string) ($_POST['contenu'] ?? ''));

        if ($idPublication <= 0) throw new RuntimeException("Publication invalide.");
        if ($contenu === '') throw new RuntimeException("Le commentaire ne peut pas être vide.");
        if (mb_strlen($contenu) > 5000) throw new RuntimeException("Le commentaire est trop long.");
        if (!publicationAccessible($pdo, $idPublication)) throw new RuntimeException("Cette publication n'est pas accessible.");

        $pdo->beginTransaction();
        try {
            $pdo->prepare("INSERT INTO commentaires (id_publication, id_utilisateur, contenu, statut) VALUES (?, ?, ?, 'actif')")
                ->execute([$idPublication, $idUtilisateur, $contenu]);

            $idCommentaire = (int) $pdo->lastInsertId();

            $idAuteur = getPublicationAuthorId($pdo, $idPublication);
            if ($idAuteur !== null && $idAuteur !== $idUtilisateur) {
                createNotification(
                    $pdo, $idAuteur, $idUtilisateur,
                    'Nouveau commentaire sur votre publication',
                    nomUtilisateur($pdo, $idUtilisateur) . ' a commenté votre publication.',
                    'commentaire', 'commentaire', $idCommentaire, 'normale'
                );
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }

        $stmt = $pdo->prepare("SELECT created_at FROM commentaires WHERE id_commentaire = ? LIMIT 1");
        $stmt->execute([$idCommentaire]);
        $createdAt = $stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT prenom, nom FROM utilisateurs WHERE id_utilisateur = ? LIMIT 1");
        $stmt->execute([$idUtilisateur]);
        $u = $stmt->fetch(PDO::FETCH_ASSOC);

        $commentaire = [
            'id_commentaire' => $idCommentaire,
            'id_utilisateur' => $idUtilisateur,
            'auteur' => trim(($u['prenom'] ?? '') . ' ' . ($u['nom'] ?? '')),
            'photo'  => rcGetPhoto($pdo, $idUtilisateur),
            'contenu' => $contenu,
            'temps'  => timeAgoFr($createdAt),
            'est_moi' => true,
        ];

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM commentaires WHERE id_publication = ? AND statut = 'actif'");
        $stmt->execute([$idPublication]);

        jsonResponse([
            'success' => true,
            'nb_commentaires' => (int) $stmt->fetchColumn(),
            'commentaire' => $commentaire,
        ]);
    }

    /*======================================================
    SUPPRIMER COMMENTAIRE
    ======================================================*/
    elseif ($action === 'delete_comment') {

        $idCommentaire = (int) ($_POST['id_commentaire'] ?? 0);
        if ($idCommentaire <= 0) throw new RuntimeException("Commentaire invalide.");

        $stmt = $pdo->prepare("
            SELECT id_utilisateur, id_publication FROM commentaires
            WHERE id_commentaire = ? AND statut = 'actif' LIMIT 1
        ");
        $stmt->execute([$idCommentaire]);
        $commentaire = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$commentaire) throw new RuntimeException("Commentaire introuvable.");
        if ((int) $commentaire['id_utilisateur'] !== $idUtilisateur) {
            throw new RuntimeException("Vous ne pouvez pas supprimer ce commentaire.");
        }

        $stmt = $pdo->prepare("
            UPDATE commentaires SET statut = 'supprime', updated_at = NOW()
            WHERE id_commentaire = ? AND id_utilisateur = ?
        ");
        $stmt->execute([$idCommentaire, $idUtilisateur]);

        if ($stmt->rowCount() === 0) throw new RuntimeException("Impossible de supprimer ce commentaire.");

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM commentaires WHERE id_publication = ? AND statut = 'actif'");
        $stmt->execute([(int) $commentaire['id_publication']]);

        jsonResponse([
            'success' => true,
            'message' => 'Commentaire supprimé.',
            'id_commentaire' => $idCommentaire,
            'nb_commentaires' => (int) $stmt->fetchColumn(),
        ]);
    }

    /*======================================================
    PARTAGE
    ======================================================*/
    elseif ($action === 'share_publication') {

        $idPublication = (int) ($_POST['id_publication'] ?? 0);
        if ($idPublication <= 0) throw new RuntimeException("Publication invalide.");
        if (!publicationAccessible($pdo, $idPublication)) throw new RuntimeException("Cette publication n'est pas accessible.");

        $stmt = $pdo->prepare("SELECT 1 FROM partages WHERE id_publication = ? AND id_utilisateur = ? LIMIT 1");
        $stmt->execute([$idPublication, $idUtilisateur]);
        if ($stmt->fetchColumn()) throw new RuntimeException("Vous avez déjà partagé cette publication.");

        $pdo->beginTransaction();
        try {
            $pdo->prepare("INSERT INTO partages (id_publication, id_utilisateur) VALUES (?, ?)")
                ->execute([$idPublication, $idUtilisateur]);

            $idAuteur = getPublicationAuthorId($pdo, $idPublication);
            if ($idAuteur !== null && $idAuteur !== $idUtilisateur) {
                createNotification(
                    $pdo, $idAuteur, $idUtilisateur,
                    'Votre publication a été partagée',
                    nomUtilisateur($pdo, $idUtilisateur) . ' a partagé votre publication.',
                    'publication', 'publication', $idPublication, 'normale'
                );
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM partages WHERE id_publication = ?");
        $stmt->execute([$idPublication]);

        jsonResponse(['success' => true, 'nb_partages' => (int) $stmt->fetchColumn()]);
    }

    else {
        throw new RuntimeException("Action inconnue : " . ($action !== '' ? $action : 'aucune action'));
    }

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
}