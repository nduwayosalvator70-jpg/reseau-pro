<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

/* ✅ Accepte les 2 rôles */
$user = checkAuth(['candidat', 'recruteur']);
$pdo  = Database::connect();

$idUtilisateur = (int) ($user['id_utilisateur'] ?? $user['id'] ?? 0);

if ($idUtilisateur <= 0) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Utilisateur introuvable.'], JSON_UNESCAPED_UNICODE);
    exit;
}

const VD_BATCH_SIZE = 5;

$GLOBALS['__vd_photo_cache'] = [];

/*==========================================================
HELPERS
==========================================================*/

function jsonResponse(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function vdPhotoUrl(?string $chemin): string
{
    if (empty($chemin)) return rtrim(BASE_URL, '/') . '/assets/images/default-avatar.png';
    if (str_starts_with($chemin, 'http')) return $chemin;
    return rtrim(BASE_URL, '/') . '/' . ltrim($chemin, '/');
}

function vdVideoUrl(?string $chemin): string
{
    if (empty($chemin)) return '';
    if (str_starts_with($chemin, 'http')) return $chemin;
    return rtrim(BASE_URL, '/') . '/' . ltrim($chemin, '/');
}

function vdGetPhoto(PDO $pdo, int $idUtilisateur): string
{
    if (isset($GLOBALS['__vd_photo_cache'][$idUtilisateur])) {
        return $GLOBALS['__vd_photo_cache'][$idUtilisateur];
    }
    try {
        $stmt = $pdo->prepare("
            SELECT chemin_fichier FROM medias_profil
            WHERE id_utilisateur = ? AND type_media = 'photo_profil' AND est_actif = 1
            ORDER BY id_media DESC LIMIT 1
        ");
        $stmt->execute([$idUtilisateur]);
        $photo = $stmt->fetchColumn();
        $url = vdPhotoUrl($photo !== false ? (string) $photo : null);
    } catch (Throwable $e) {
        $url = vdPhotoUrl(null);
    }
    $GLOBALS['__vd_photo_cache'][$idUtilisateur] = $url;
    return $url;
}

function vdPreloadPhotos(PDO $pdo, array $ids): void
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
        $GLOBALS['__vd_photo_cache'][$id] = vdPhotoUrl($row['chemin_fichier']);
        $found[$id] = true;
    }
    foreach ($ids as $id) {
        if (!isset($found[$id])) $GLOBALS['__vd_photo_cache'][$id] = vdPhotoUrl(null);
    }
}

function timeAgoFr(string $datetime): string
{
    $ts = strtotime($datetime);
    if (!$ts) return '';
    $diff = time() - $ts;
    if ($diff < 60) return "À l'instant";
    if ($diff < 3600) return "Il y a " . floor($diff / 60) . " min";
    if ($diff < 86400) return "Il y a " . floor($diff / 3600) . " h";
    if ($diff < 7 * 86400) return "Il y a " . floor($diff / 86400) . " j";
    return date('d/m/Y', $ts);
}

/*==========================================================
BATCH — Récupération des vidéos
==========================================================*/

function buildVideoItems(PDO $pdo, array $publications, int $idUtilisateur): array
{
    if (empty($publications)) return [];

    $idsPub = array_map(fn($p) => (int) $p['id_publication'], $publications);
    $idsAuteurs = array_map(fn($p) => (int) $p['id_utilisateur'], $publications);
    $ph = implode(',', array_fill(0, count($idsPub), '?'));

    vdPreloadPhotos($pdo, $idsAuteurs);

    /* Vidéo de chaque publication */
    $stmt = $pdo->prepare("
        SELECT id_publication, chemin_fichier FROM medias
        WHERE id_publication IN ($ph) AND type_media = 'video'
        ORDER BY id_publication ASC, id_media ASC
    ");
    $stmt->execute($idsPub);

    $videosParPub = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $idPub = (int) $row['id_publication'];
        if (!isset($videosParPub[$idPub])) {
            $videosParPub[$idPub] = vdVideoUrl($row['chemin_fichier']);
        }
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

    /* Tags */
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
        $tagsParPub[(int) $row['id_publication']][] = [
            'id_tag'  => (int) $row['id_tag'],
            'nom_tag' => $row['nom_tag'],
            'slug'    => $row['slug'],
        ];
    }

    $result = [];
    foreach ($publications as $p) {
        $idPub = (int) $p['id_publication'];
        if (empty($videosParPub[$idPub])) continue;

        $idAuteur = (int) $p['id_utilisateur'];

        $result[] = [
            'id_publication' => $idPub,
            'video_url'      => $videosParPub[$idPub],
            'auteur' => [
                'id'    => $idAuteur,
                'nom'   => trim(($p['prenom'] ?? '') . ' ' . ($p['nom'] ?? '')) ?: 'Utilisateur',
                'titre' => $p['titre_professionnel'] ?? '',
                'photo' => vdGetPhoto($pdo, $idAuteur),
            ],
            'contenu'      => $p['contenu'] ?? '',
            'tags'         => $tagsParPub[$idPub] ?? [],
            'temps_ecoule' => timeAgoFr((string) $p['created_at']),
            'nb_reactions'    => $compteurs[$idPub]['nb_reactions']    ?? 0,
            'nb_commentaires' => $compteurs[$idPub]['nb_commentaires'] ?? 0,
            'nb_partages'     => $compteurs[$idPub]['nb_partages']     ?? 0,
            'ma_reaction'     => $maReaction[$idPub] ?? null,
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

try {

    if ($action === 'get_video_feed') {

        $offset    = max(0, (int) ($_POST['offset'] ?? 0));
        $startId   = max(0, (int) ($_POST['start_id'] ?? 0));
        $filterTag = trim((string) ($_POST['filter_tag'] ?? ''));

        $items = [];

        /* 1. Charger en PREMIER la vidéo cliquée */
        if ($startId > 0 && $offset === 0) {
            $stmt = $pdo->prepare("
                SELECT p.*, u.nom, u.prenom, pr.titre_professionnel
                FROM publications p
                INNER JOIN utilisateurs u ON u.id_utilisateur = p.id_utilisateur
                LEFT JOIN profils pr ON pr.id_utilisateur = u.id_utilisateur
                INNER JOIN medias m ON m.id_publication = p.id_publication AND m.type_media = 'video'
                WHERE p.id_publication = ?
                  AND p.statut = 'actif'
                  AND (p.visibilite = 'public' OR p.visibilite = 'connexions')
                LIMIT 1
            ");
            $stmt->execute([$startId]);
            $start = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($start) {
                $items = array_merge($items, buildVideoItems($pdo, [$start], $idUtilisateur));
            }
        }

        /* 2. Charger les autres vidéos */
        $sql = "
            SELECT DISTINCT p.*, u.nom, u.prenom, pr.titre_professionnel
            FROM publications p
            INNER JOIN utilisateurs u ON u.id_utilisateur = p.id_utilisateur
            LEFT JOIN profils pr ON pr.id_utilisateur = u.id_utilisateur
            INNER JOIN medias m ON m.id_publication = p.id_publication AND m.type_media = 'video'
            WHERE p.statut = 'actif'
              AND (p.visibilite = 'public' OR p.visibilite = 'connexions')
        ";
        $params = [];
        if ($startId > 0) { $sql .= " AND p.id_publication != ? "; $params[] = $startId; }
        if ($filterTag !== '') {
            $sql .= " AND EXISTS (SELECT 1 FROM publication_tags pt INNER JOIN tags t ON t.id_tag = pt.id_tag
                WHERE pt.id_publication = p.id_publication AND t.slug = ?)";
            $params[] = $filterTag;
        }
        $sql .= " ORDER BY p.created_at DESC, p.id_publication DESC LIMIT ? OFFSET ?";
        $params[] = VD_BATCH_SIZE;
        $params[] = $offset;

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($rows)) {
            $items = array_merge($items, buildVideoItems($pdo, $rows, $idUtilisateur));
        }

        jsonResponse([
            'success'     => true,
            'items'       => $items,
            'next_offset' => $offset + count($rows),
            'has_more'    => count($rows) >= VD_BATCH_SIZE,
        ]);
    }

    elseif ($action === 'toggle_reaction') {
        $idPublication = (int) ($_POST['id_publication'] ?? 0);
        if ($idPublication <= 0) throw new RuntimeException("Publication invalide.");

        $stmt = $pdo->prepare("SELECT id_reaction FROM reactions WHERE id_publication = ? AND id_utilisateur = ? LIMIT 1");
        $stmt->execute([$idPublication, $idUtilisateur]);
        $existant = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existant) {
            $pdo->prepare("DELETE FROM reactions WHERE id_reaction = ?")->execute([$existant['id_reaction']]);
            $maReaction = null;
        } else {
            $pdo->prepare("INSERT INTO reactions (id_publication, id_utilisateur, type_reaction) VALUES (?, ?, 'like')")
                ->execute([$idPublication, $idUtilisateur]);
            $maReaction = 'like';
        }

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM reactions WHERE id_publication = ?");
        $stmt->execute([$idPublication]);
        jsonResponse(['success' => true, 'nb_reactions' => (int) $stmt->fetchColumn(), 'ma_reaction' => $maReaction]);
    }

    elseif ($action === 'get_comments') {
        $idPublication = (int) ($_POST['id_publication'] ?? 0);
        if ($idPublication <= 0) throw new RuntimeException("Publication invalide.");

        $stmt = $pdo->prepare("
            SELECT c.id_commentaire, c.contenu, c.created_at, u.id_utilisateur, u.nom, u.prenom
            FROM commentaires c
            INNER JOIN utilisateurs u ON u.id_utilisateur = c.id_utilisateur
            WHERE c.id_publication = ? AND c.statut = 'actif'
            ORDER BY c.created_at ASC LIMIT 50
        ");
        $stmt->execute([$idPublication]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($rows)) {
            vdPreloadPhotos($pdo, array_map(fn($r) => (int) $r['id_utilisateur'], $rows));
        }

        $commentaires = [];
        foreach ($rows as $row) {
            $idCom = (int) $row['id_utilisateur'];
            $commentaires[] = [
                'id_commentaire' => (int) $row['id_commentaire'],
                'auteur' => trim(($row['prenom'] ?? '') . ' ' . ($row['nom'] ?? '')),
                'photo'  => vdGetPhoto($pdo, $idCom),
                'contenu' => $row['contenu'],
                'temps'  => timeAgoFr((string) $row['created_at']),
                'est_moi' => $idCom === $idUtilisateur,
            ];
        }
        jsonResponse(['success' => true, 'commentaires' => $commentaires]);
    }

    elseif ($action === 'add_comment') {
        $idPublication = (int) ($_POST['id_publication'] ?? 0);
        $contenu = trim((string) ($_POST['contenu'] ?? ''));

        if ($idPublication <= 0) throw new RuntimeException("Publication invalide.");
        if ($contenu === '') throw new RuntimeException("Le commentaire est vide.");
        if (mb_strlen($contenu) > 1000) throw new RuntimeException("Trop long.");

        $pdo->prepare("INSERT INTO commentaires (id_publication, id_utilisateur, contenu, statut) VALUES (?, ?, ?, 'actif')")
            ->execute([$idPublication, $idUtilisateur, $contenu]);

        $idCommentaire = (int) $pdo->lastInsertId();

        $stmt = $pdo->prepare("SELECT created_at FROM commentaires WHERE id_commentaire = ? LIMIT 1");
        $stmt->execute([$idCommentaire]);
        $createdAt = $stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT prenom, nom FROM utilisateurs WHERE id_utilisateur = ? LIMIT 1");
        $stmt->execute([$idUtilisateur]);
        $u = $stmt->fetch(PDO::FETCH_ASSOC);

        $commentaire = [
            'id_commentaire' => $idCommentaire,
            'auteur' => trim(($u['prenom'] ?? '') . ' ' . ($u['nom'] ?? '')),
            'photo'  => vdGetPhoto($pdo, $idUtilisateur),
            'contenu' => $contenu,
            'temps'  => timeAgoFr($createdAt),
            'est_moi' => true,
        ];

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM commentaires WHERE id_publication = ? AND statut = 'actif'");
        $stmt->execute([$idPublication]);

        jsonResponse([
            'success' => true,
            'commentaire' => $commentaire,
            'nb_commentaires' => (int) $stmt->fetchColumn(),
        ]);
    }

    elseif ($action === 'share_publication') {
        $idPublication = (int) ($_POST['id_publication'] ?? 0);
        if ($idPublication <= 0) throw new RuntimeException("Publication invalide.");

        $stmt = $pdo->prepare("SELECT 1 FROM partages WHERE id_publication = ? AND id_utilisateur = ? LIMIT 1");
        $stmt->execute([$idPublication, $idUtilisateur]);
        if ($stmt->fetchColumn()) throw new RuntimeException("Vous avez déjà partagé.");

        $pdo->prepare("INSERT INTO partages (id_publication, id_utilisateur) VALUES (?, ?)")
            ->execute([$idPublication, $idUtilisateur]);

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM partages WHERE id_publication = ?");
        $stmt->execute([$idPublication]);
        jsonResponse(['success' => true, 'nb_partages' => (int) $stmt->fetchColumn()]);
    }

    else {
        throw new RuntimeException("Action inconnue.");
    }

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
}