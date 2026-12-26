<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['candidat']);
$pdo  = Database::connect();

$idUtilisateur = (int) ($user['id_utilisateur'] ?? $user['id'] ?? 0);

if ($idUtilisateur <= 0) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Utilisateur introuvable.'], JSON_UNESCAPED_UNICODE);
    exit;
}

/*==========================================================
CONFIGURATION
==========================================================*/

const AC_FEED_PATTERN = [
    ['type' => 'publication',         'count' => 2],
    ['type' => 'decouvrir',           'count' => 1],
    ['type' => 'publication',         'count' => 2],
    ['type' => 'offre',               'count' => 1],
    ['type' => 'publication',         'count' => 2],
    ['type' => 'offres_recommandees', 'count' => 1],
];

const AC_IMAGE_EXTENSIONS    = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
const AC_VIDEO_EXTENSIONS    = ['mp4', 'webm', 'mov', 'm4v', 'ogv'];
const AC_DOCUMENT_EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt'];

const AC_MAX_FILE_SIZE  = 15728640;
const AC_MAX_VIDEO_SIZE = 52428800;

/*==========================================================
CACHES STATIQUES
==========================================================*/

$GLOBALS['__photo_cache'] = [];
$GLOBALS['__saved_cache'] = [];

/*==========================================================
HELPERS
==========================================================*/

function jsonResponse(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function photoUrl(?string $chemin): string
{
    $chemin = trim((string) $chemin);
    if ($chemin === '') return BASE_URL . 'assets/images/default-avatar.png';
    if (str_starts_with($chemin, 'http://') || str_starts_with($chemin, 'https://') || str_starts_with($chemin, '/')) return $chemin;
    return BASE_URL . ltrim($chemin, '/');
}

function logoUrl(?string $logo): string
{
    $logo = trim((string) $logo);
    if ($logo === '') return BASE_URL . 'assets/images/default-company.png';
    if (str_starts_with($logo, 'http://') || str_starts_with($logo, 'https://') || str_starts_with($logo, '/')) return $logo;
    return BASE_URL . 'uploads/entreprises/' . ltrim($logo, '/');
}

function timeAgoFr(?string $date): string
{
    if (!$date) return '';
    $timestamp = strtotime($date);
    if (!$timestamp) return '';
    $diff = time() - $timestamp;
    if ($diff < 60) return "À l'instant";
    $minutes = (int) floor($diff / 60);
    if ($minutes < 60) return $minutes . ' min';
    $hours = (int) floor($minutes / 60);
    if ($hours < 24) return $hours . ' h';
    $days = (int) floor($hours / 24);
    if ($days < 7) return $days . ' j';
    if ($days < 30) return (int) floor($days / 7) . ' sem';
    if ($days < 365) return (int) floor($days / 30) . ' mois';
    return (int) floor($days / 365) . ' an(s)';
}

function getPhoto(PDO $pdo, int $idUtilisateur): string
{
    if (isset($GLOBALS['__photo_cache'][$idUtilisateur])) return $GLOBALS['__photo_cache'][$idUtilisateur];
    try {
        $stmt = $pdo->prepare("
            SELECT chemin_fichier FROM medias_profil
            WHERE id_utilisateur = ? AND type_media = 'photo_profil' AND est_actif = 1
            ORDER BY id_media DESC LIMIT 1
        ");
        $stmt->execute([$idUtilisateur]);
        $photo = $stmt->fetchColumn();
        $url = photoUrl($photo ?: null);
    } catch (Throwable $e) {
        $url = photoUrl(null);
    }
    $GLOBALS['__photo_cache'][$idUtilisateur] = $url;
    return $url;
}

function offreEstSauvegardee(PDO $pdo, int $idUtilisateur, int $idOffre): bool
{
    $key = $idUtilisateur . '_' . $idOffre;
    if (isset($GLOBALS['__saved_cache'][$key])) return $GLOBALS['__saved_cache'][$key];
    $stmt = $pdo->prepare("SELECT 1 FROM offres_sauvegardees WHERE id_utilisateur = ? AND id_offre = ? LIMIT 1");
    $stmt->execute([$idUtilisateur, $idOffre]);
    $result = (bool) $stmt->fetchColumn();
    $GLOBALS['__saved_cache'][$key] = $result;
    return $result;
}

function preloadSavedOffers(PDO $pdo, int $idUtilisateur, array $idOffres): void
{
    if (empty($idOffres)) return;
    $idOffres = array_values(array_unique(array_map('intval', $idOffres)));
    $placeholders = implode(',', array_fill(0, count($idOffres), '?'));
    $stmt = $pdo->prepare("SELECT id_offre FROM offres_sauvegardees WHERE id_utilisateur = ? AND id_offre IN ($placeholders)");
    $stmt->execute(array_merge([$idUtilisateur], $idOffres));
    $saved = $stmt->fetchAll(PDO::FETCH_COLUMN);
    foreach ($idOffres as $idOffre) $GLOBALS['__saved_cache'][$idUtilisateur . '_' . $idOffre] = false;
    foreach ($saved as $idOffre) $GLOBALS['__saved_cache'][$idUtilisateur . '_' . (int) $idOffre] = true;
}

function preloadPhotos(PDO $pdo, array $idUtilisateurs): void
{
    if (empty($idUtilisateurs)) return;
    $idUtilisateurs = array_values(array_unique(array_map('intval', $idUtilisateurs)));
    $placeholders = implode(',', array_fill(0, count($idUtilisateurs), '?'));
    $stmt = $pdo->prepare("
        SELECT mp.id_utilisateur, mp.chemin_fichier
        FROM medias_profil mp
        INNER JOIN (
            SELECT id_utilisateur, MAX(id_media) AS max_id
            FROM medias_profil
            WHERE type_media = 'photo_profil' AND est_actif = 1 AND id_utilisateur IN ($placeholders)
            GROUP BY id_utilisateur
        ) latest ON latest.max_id = mp.id_media
    ");
    $stmt->execute($idUtilisateurs);
    $found = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $id = (int) $row['id_utilisateur'];
        $GLOBALS['__photo_cache'][$id] = photoUrl($row['chemin_fichier']);
        $found[$id] = true;
    }
    foreach ($idUtilisateurs as $id) {
        if (!isset($found[$id])) $GLOBALS['__photo_cache'][$id] = photoUrl(null);
    }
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
    PDO $pdo, int $idDestinataire, int $idEmetteur, string $titre, string $message,
    string $typeNotification, string $referenceType, int $referenceId, string $priorite = 'normale'
): void {
    if ($idDestinataire <= 0 || $idEmetteur <= 0 || $idDestinataire === $idEmetteur) return;
    $titre = mb_substr($titre, 0, 150);
    $stmt = $pdo->prepare("
        INSERT INTO notifications
            (id_utilisateur, id_emetteur, titre, message, type_notification, reference_id, reference_type, priorite, lu, canal, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 'app', NOW())
    ");
    $stmt->execute([$idDestinataire, $idEmetteur, $titre, $message, $typeNotification, $referenceId, $referenceType, $priorite]);
}

/*==========================================================
➕ EXTRACTION DES TAGS (#hashtags)
==========================================================*/

/*==========================================================
➕ SLUGIFY
==========================================================*/

function slugify(string $text): string
{
    $text = mb_strtolower(trim($text));

    /* Remplace tout ce qui n'est pas lettre/chiffre Unicode par un tiret */
    $slug = preg_replace('/[^\p{L}\p{N}]+/u', '-', $text);

    /* Supprime les tirets en début/fin */
    $slug = trim((string) $slug, '-');

    return $slug;
}

/*==========================================================
➕ EXTRACTION DES TAGS (#hashtags)
==========================================================*/

function extractTags(string $contenu): array
{
    $tags = [];

    /* Regex : # suivi de lettres/chiffres/underscore/tirets (2 à 50) */
    if (!preg_match_all('/#([\p{L}\p{N}_-]{2,50})/u', $contenu, $matches)) {
        return [];
    }

    foreach ($matches[1] as $tag) {
        $nomTag = mb_strtolower(trim($tag));
        if ($nomTag === '') continue;

        $slug = slugify($nomTag);
        if ($slug === '') continue;

        $tags[$slug] = [
            'nom_tag' => $nomTag,
            'slug'    => $slug,
        ];

        /* ➕ Limite à 10 tags max par publication */
        if (count($tags) >= 10) break;
    }

    return array_values($tags);
}

/*==========================================================
PUBLICATIONS
==========================================================*/

function buildPublicationItems(PDO $pdo, array $publications, int $idUtilisateur): array
{
    if (empty($publications)) return [];
    $idsPublications = array_map(fn($p) => (int) $p['id_publication'], $publications);
    $idsAuteurs = array_map(fn($p) => (int) $p['id_utilisateur'], $publications);
    $placeholders = implode(',', array_fill(0, count($idsPublications), '?'));

    preloadPhotos($pdo, $idsAuteurs);

    /* Médias */
    $stmt = $pdo->prepare("
        SELECT id_publication, id_media, chemin_fichier, type_media FROM medias
        WHERE id_publication IN ($placeholders)
        ORDER BY id_publication ASC, id_media ASC
    ");
    $stmt->execute($idsPublications);
    $mediasParPub = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $idPub = (int) $row['id_publication'];
        $mediasParPub[$idPub][] = [
            'id_media' => (int) $row['id_media'],
            'url'      => photoUrl($row['chemin_fichier']),
            'type'     => strtolower((string) $row['type_media']),
        ];
    }

    /* Compteurs */
    $stmt = $pdo->prepare("
        SELECT p.id_publication,
            (SELECT COUNT(*) FROM reactions r WHERE r.id_publication = p.id_publication) AS nb_reactions,
            (SELECT COUNT(*) FROM commentaires c WHERE c.id_publication = p.id_publication AND c.statut = 'actif') AS nb_commentaires,
            (SELECT COUNT(*) FROM partages pa WHERE pa.id_publication = p.id_publication) AS nb_partages
        FROM publications p WHERE p.id_publication IN ($placeholders)
    ");
    $stmt->execute($idsPublications);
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
        WHERE id_publication IN ($placeholders) AND id_utilisateur = ?
    ");
    $stmt->execute(array_merge($idsPublications, [$idUtilisateur]));
    $maReaction = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) $maReaction[(int) $row['id_publication']] = $row['type_reaction'];

    /* Mes partages */
    $stmt = $pdo->prepare("
        SELECT id_publication FROM partages
        WHERE id_publication IN ($placeholders) AND id_utilisateur = ?
    ");
    $stmt->execute(array_merge($idsPublications, [$idUtilisateur]));
    $mesPartages = array_flip(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));

    /* ➕ CHARGEMENT DES TAGS EN BATCH */
    $stmt = $pdo->prepare("
        SELECT pt.id_publication, t.id_tag, t.nom_tag, t.slug
        FROM publication_tags pt
        INNER JOIN tags t ON t.id_tag = pt.id_tag
        WHERE pt.id_publication IN ($placeholders)
        ORDER BY t.nom_tag ASC
    ");
    $stmt->execute($idsPublications);

    $tagsParPub = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $idPub = (int) $row['id_publication'];
        $tagsParPub[$idPub][] = [
            'id_tag'  => (int) $row['id_tag'],
            'nom_tag' => $row['nom_tag'],
            'slug'    => $row['slug'],
        ];
    }

    $result = [];
    foreach ($publications as $p) {
        $idPublication = (int) $p['id_publication'];
        $idAuteur = (int) $p['id_utilisateur'];
        $result[] = [
            'kind' => 'publication',
            'id_publication' => $idPublication,
            'auteur' => [
                'id'    => $idAuteur,
                'nom'   => trim(($p['prenom'] ?? '') . ' ' . ($p['nom'] ?? '')),
                'titre' => $p['titre_professionnel'] ?? '',
                'photo' => getPhoto($pdo, $idAuteur),
            ],
            'contenu'          => $p['contenu'] ?? '',
            'type_publication' => $p['type_publication'] ?? '',
            'medias'           => $mediasParPub[$idPublication] ?? [],
            'temps_ecoule'     => timeAgoFr($p['created_at'] ?? null),

            /* ➕ NOUVEAU */
            'tags' => $tagsParPub[$idPublication] ?? [],

            'nb_reactions'     => $compteurs[$idPublication]['nb_reactions']    ?? 0,
            'nb_commentaires'  => $compteurs[$idPublication]['nb_commentaires'] ?? 0,
            'nb_partages'      => $compteurs[$idPublication]['nb_partages']     ?? 0,
            'ma_reaction'      => $maReaction[$idPublication] ?? null,
            'deja_partage'     => isset($mesPartages[$idPublication]),
            'est_moi'          => $idAuteur === $idUtilisateur,
        ];
    }
    return $result;
}

function buildPublicationItem(PDO $pdo, array $publication, int $idUtilisateur): array
{
    $items = buildPublicationItems($pdo, [$publication], $idUtilisateur);
    return $items[0] ?? [];
}

/*==========================================================
OFFRES
==========================================================*/

function scoreOffreSimplifie(PDO $pdo, int $idUtilisateur, array $offre): int
{
    $score = 0;
    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT oc.id_competence)
        FROM postes_offre po
        INNER JOIN offre_competences oc ON oc.id_poste = po.id_poste
        INNER JOIN utilisateur_competence uc ON uc.id_competence = oc.id_competence
        WHERE po.id_offre = ? AND uc.id_utilisateur = ?
    ");
    $stmt->execute([(int) $offre['id_offre'], $idUtilisateur]);
    $competencesCommunes = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT oc.id_competence)
        FROM postes_offre po
        INNER JOIN offre_competences oc ON oc.id_poste = po.id_poste
        WHERE po.id_offre = ?
    ");
    $stmt->execute([(int) $offre['id_offre']]);
    $totalCompetences = (int) $stmt->fetchColumn();
    if ($totalCompetences > 0) $score += (int) round(($competencesCommunes / $totalCompetences) * 70);

    $stmt = $pdo->prepare("SELECT titre_professionnel FROM profils WHERE id_utilisateur = ? LIMIT 1");
    $stmt->execute([$idUtilisateur]);
    $titreProfil = strtolower(trim((string) $stmt->fetchColumn()));
    $titreOffre = strtolower(trim((string) ($offre['titre'] ?? '')));
    if ($titreProfil !== '' && $titreOffre !== '') {
        foreach (preg_split('/\s+/', $titreProfil) as $mot) {
            $mot = trim($mot);
            if (mb_strlen($mot) >= 4 && mb_stripos($titreOffre, $mot) !== false) { $score += 15; break; }
        }
    }

    $stmt = $pdo->prepare("SELECT province FROM adresses WHERE id_utilisateur = ? ORDER BY id_adresse DESC LIMIT 1");
    $stmt->execute([$idUtilisateur]);
    $province = strtolower(trim((string) $stmt->fetchColumn()));
    $lieuOffre = strtolower(trim((string) ($offre['lieu'] ?? '')));
    if ($province !== '' && $lieuOffre !== '' && mb_stripos($lieuOffre, $province) !== false) $score += 15;

    return min(100, $score);
}

function buildOffreItem(PDO $pdo, array $offre, int $idUtilisateur): array
{
    $idOffre = (int) $offre['id_offre'];
    $stmt = $pdo->prepare("
        SELECT c.id_candidature, c.id_poste, c.statut, c.date_candidature
        FROM candidatures c
        INNER JOIN postes_offre po ON po.id_poste = c.id_poste AND po.id_offre = c.id_offre
        WHERE c.id_offre = ? AND c.id_utilisateur = ? AND c.archive = 0
        ORDER BY c.date_candidature DESC, c.id_candidature DESC
    ");
    $stmt->execute([$idOffre, $idUtilisateur]);
    $candidatures = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $dejaPostule = count($candidatures) > 0;
    $idCandidature = $dejaPostule ? (int) $candidatures[0]['id_candidature'] : null;

    $stmt = $pdo->prepare("
        SELECT DISTINCT c.nom_competence
        FROM postes_offre po
        INNER JOIN offre_competences oc ON oc.id_poste = po.id_poste
        INNER JOIN competences c ON c.id_competence = oc.id_competence
        WHERE po.id_offre = ?
        ORDER BY c.nom_competence ASC LIMIT 6
    ");
    $stmt->execute([$idOffre]);
    $competences = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $dejaSauvegardee = offreEstSauvegardee($pdo, $idUtilisateur, $idOffre);
    $score = scoreOffreSimplifie($pdo, $idUtilisateur, $offre);

    $badge = '';
    if ($score >= 80) $badge = 'Très bon profil';
    elseif ($score >= 60) $badge = 'Bonne correspondance';
    elseif ($score >= 40) $badge = 'Correspondance';

    return [
        'kind' => 'offre',
        'id_offre' => $idOffre,
        'entreprise' => [
            'nom'  => $offre['entreprise_nom'] ?? 'Entreprise',
            'logo' => logoUrl($offre['entreprise_logo'] ?? null),
        ],
        'titre' => $offre['titre'] ?? '',
        'lieu' => $offre['lieu'] ?? '',
        'type_contrat' => $offre['type_contrat'] ?? '',
        'date_publication' => timeAgoFr($offre['date_publication'] ?? null),
        'description' => mb_strimwidth(trim((string) ($offre['description'] ?? '')), 0, 260, '...'),
        'competences' => $competences,
        'badge' => $badge,
        'score' => $score,
        'deja_postule' => $dejaPostule,
        'id_candidature' => $idCandidature,
        'deja_sauvegardee' => $dejaSauvegardee,
    ];
}

/*==========================================================
PERSONNES À DÉCOUVRIR
==========================================================*/

function getDiscoverPeople(PDO $pdo, int $idUtilisateur, int $offset): array
{
    $stmt = $pdo->prepare("
        SELECT u.id_utilisateur, u.nom, u.prenom, u.type_utilisateur,
               p.titre_professionnel, a.province, a.commune
        FROM utilisateurs u
        LEFT JOIN profils p  ON p.id_utilisateur = u.id_utilisateur
        LEFT JOIN adresses a ON a.id_utilisateur = u.id_utilisateur
        WHERE u.id_utilisateur != ?
          AND u.type_utilisateur IN ('candidat', 'recruteur')
          AND u.statut_compte = 'actif'
          AND NOT EXISTS (
              SELECT 1 FROM connexions c
              WHERE (c.expediteur = ? AND c.destinataire = u.id_utilisateur)
                 OR (c.expediteur = u.id_utilisateur AND c.destinataire = ?)
          )
        ORDER BY u.id_utilisateur DESC LIMIT 8 OFFSET ?
    ");
    $stmt->execute([$idUtilisateur, $idUtilisateur, $idUtilisateur, $offset]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($rows)) return [];

    $ids = array_map(fn($r) => (int) $r['id_utilisateur'], $rows);
    preloadPhotos($pdo, $ids);

    $stmt = $pdo->prepare("
        SELECT CASE WHEN expediteur = ? THEN destinataire ELSE expediteur END AS id_ami
        FROM connexions WHERE (expediteur = ? OR destinataire = ?) AND statut = 'acceptee'
    ");
    $stmt->execute([$idUtilisateur, $idUtilisateur, $idUtilisateur]);
    $mesAmis = array_flip(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("
        SELECT
            CASE WHEN expediteur IN ($placeholders) THEN expediteur ELSE destinataire END AS id_candidat,
            CASE WHEN expediteur IN ($placeholders) THEN destinataire ELSE expediteur END AS id_ami
        FROM connexions
        WHERE statut = 'acceptee'
          AND (expediteur IN ($placeholders) OR destinataire IN ($placeholders))
    ");
    $stmt->execute(array_merge($ids, $ids, $ids, $ids));

    $amisParCandidat = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $amisParCandidat[(int) $row['id_candidat']][] = (int) $row['id_ami'];
    }

    $personnes = [];
    foreach ($rows as $row) {
        $id = (int) $row['id_utilisateur'];
        $leursAmis = $amisParCandidat[$id] ?? [];
        $mutuals = 0;
        foreach ($leursAmis as $ami) if (isset($mesAmis[$ami])) $mutuals++;

        $lieu = trim(
            ($row['commune'] ?? '') .
            (!empty($row['commune']) && !empty($row['province']) ? ', ' : '') .
            ($row['province'] ?? '')
        );

        $personnes[] = [
            'id'    => $id,
            'nom'   => trim(($row['prenom'] ?? '') . ' ' . ($row['nom'] ?? '')),
            'photo' => getPhoto($pdo, $id),
            'titre' => trim((string) ($row['titre_professionnel'] ?? '')),
            'lieu'  => $lieu,
            'type'  => $row['type_utilisateur'] ?? 'candidat',
            'mutuals' => $mutuals,
        ];
    }
    return $personnes;
}

/*==========================================================
OFFRES RECOMMANDÉES
==========================================================*/

function getRecommendedOffers(PDO $pdo, int $idUtilisateur, int $offset): array
{
    $stmt = $pdo->prepare("
        SELECT o.id_offre, o.titre, o.date_publication,
               e.nom AS entreprise_nom, e.logo AS entreprise_logo
        FROM offres_emploi o
        INNER JOIN entreprises e ON e.id_entreprise = o.id_entreprise
        WHERE o.statut = 'active' AND o.date_limite >= CURDATE()
          AND NOT EXISTS (
              SELECT 1 FROM candidatures c
              INNER JOIN postes_offre po ON po.id_poste = c.id_poste AND po.id_offre = c.id_offre
              WHERE c.id_offre = o.id_offre AND c.id_utilisateur = ? AND c.archive = 0
          )
        ORDER BY o.date_publication DESC, o.id_offre DESC LIMIT 8 OFFSET ?
    ");
    $stmt->execute([$idUtilisateur, $offset]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($rows)) return [];

    $ids = array_map(fn($r) => (int) $r['id_offre'], $rows);
    preloadSavedOffers($pdo, $idUtilisateur, $ids);

    $offres = [];
    foreach ($rows as $row) {
        $idOffre = (int) $row['id_offre'];
        $offres[] = [
            'id_offre' => $idOffre,
            'titre' => $row['titre'] ?? '',
            'entreprise_nom' => $row['entreprise_nom'] ?? 'Entreprise',
            'entreprise_logo' => logoUrl($row['entreprise_logo'] ?? null),
            'deja_sauvegardee' => offreEstSauvegardee($pdo, $idUtilisateur, $idOffre),
        ];
    }
    return $offres;
}

/*==========================================================
GET FEED
==========================================================*/

function actionGetFeed(PDO $pdo, int $idUtilisateur): void
{
    $publicationOffset = max(0, (int) ($_POST['publication_offset'] ?? 0));
    $offreOffset       = max(0, (int) ($_POST['offre_offset'] ?? 0));
    $decouvrirOffset   = max(0, (int) ($_POST['decouvrir_offset'] ?? 0));
    $patternIndex      = max(0, (int) ($_POST['pattern_index'] ?? 0));

    /* ➕ Filtre par tag (optionnel) */
    $filterTag = trim((string) ($_POST['filter_tag'] ?? ''));

    $patternCount = count(AC_FEED_PATTERN);
    if ($patternIndex >= $patternCount) $patternIndex = 0;

    $items = [];
    $attempts = 0;
    $hasMoreData = false;

    while (count($items) < 8 && $attempts < $patternCount * 2) {
        $pattern = AC_FEED_PATTERN[$patternIndex];
        $type = $pattern['type'];
        $count = (int) $pattern['count'];

        if ($type === 'publication') {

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

            $sql .= " ORDER BY p.created_at DESC, p.id_publication DESC LIMIT ? OFFSET ?";
            $params[] = $count;
            $params[] = $publicationOffset;

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (!empty($rows)) {
                foreach (buildPublicationItems($pdo, $rows, $idUtilisateur) as $item) $items[] = $item;
                $hasMoreData = true;
            }
            $publicationOffset += count($rows);
        }
        elseif ($type === 'decouvrir') {
            $personnes = getDiscoverPeople($pdo, $idUtilisateur, $decouvrirOffset);
            if (count($personnes) > 0) {
                $items[] = ['kind' => 'decouvrir', 'personnes' => $personnes];
                $decouvrirOffset += count($personnes);
                $hasMoreData = true;
            }
        }
        elseif ($type === 'offre') {
            $stmt = $pdo->prepare("
                SELECT o.*, e.nom AS entreprise_nom, e.logo AS entreprise_logo, e.secteur AS secteur
                FROM offres_emploi o
                INNER JOIN entreprises e ON e.id_entreprise = o.id_entreprise
                WHERE o.statut = 'active' AND o.date_limite >= CURDATE()
                ORDER BY o.date_publication DESC, o.id_offre DESC LIMIT ? OFFSET ?
            ");
            $stmt->execute([$count, $offreOffset]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) $items[] = buildOffreItem($pdo, $row, $idUtilisateur);
            if (!empty($rows)) $hasMoreData = true;
            $offreOffset += count($rows);
        }
        elseif ($type === 'offres_recommandees') {
            $offres = getRecommendedOffers($pdo, $idUtilisateur, $offreOffset);
            if (count($offres) > 0) {
                $items[] = ['kind' => 'offres_recommandees', 'offres' => $offres];
                $offreOffset += count($offres);
                $hasMoreData = true;
            }
        }

        $patternIndex++;
        if ($patternIndex >= $patternCount) $patternIndex = 0;
        $attempts++;
    }

    $hasMore = count($items) > 0 && $hasMoreData;

    jsonResponse([
        'success' => true,
        'items' => $items,
        'next_state' => [
            'publication_offset' => $publicationOffset,
            'offre_offset'       => $offreOffset,
            'decouvrir_offset'   => $decouvrirOffset,
            'pattern_index'      => $patternIndex,
            'filter_tag'         => $filterTag, /* ➕ */
        ],
        'has_more' => $hasMore,
    ]);
}

/*==========================================================
SIDEBAR
==========================================================*/

function actionGetSidebar(PDO $pdo, int $idUtilisateur): void
{
    $contexte = $_POST['contexte'] ?? 'accueil';

    if ($contexte === 'accueil') {
        $stmt = $pdo->prepare("SELECT prenom FROM utilisateurs WHERE id_utilisateur = ? LIMIT 1");
        $stmt->execute([$idUtilisateur]);
        $prenom = (string) $stmt->fetchColumn();

        $total = 4; $complete = 0;
        foreach (['profils', 'experiences', 'formations', 'utilisateur_competence'] as $table) {
            $stmt = $pdo->prepare("SELECT 1 FROM $table WHERE id_utilisateur = ? LIMIT 1");
            $stmt->execute([$idUtilisateur]);
            if ($stmt->fetchColumn()) $complete++;
        }
        $progression = (int) round(($complete / $total) * 100);

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM connexions WHERE destinataire = ? AND statut = 'en_attente'");
        $stmt->execute([$idUtilisateur]);
        $invitationsRecues = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare("
            SELECT DISTINCT o.id_offre, o.titre, o.date_limite
            FROM candidatures c
            INNER JOIN offres_emploi o ON o.id_offre = c.id_offre
            INNER JOIN postes_offre po ON po.id_poste = c.id_poste AND po.id_offre = c.id_offre
            WHERE c.id_utilisateur = ? AND c.archive = 0
              AND o.date_limite >= CURDATE()
              AND c.statut IN ('entretien', 'test_technique', 'negociation')
            ORDER BY o.date_limite ASC LIMIT 3
        ");
        $stmt->execute([$idUtilisateur]);
        $echeances = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $echeances[] = [
                'titre' => $row['titre'],
                'date'  => date('d/m/Y', strtotime($row['date_limite'])),
            ];
        }

        $notifications = [];
        try {
            $stmt = $pdo->prepare("
                SELECT titre, message, created_at FROM notifications
                WHERE id_utilisateur = ? AND canal = 'app' AND lu = 0
                ORDER BY created_at DESC LIMIT 3
            ");
            $stmt->execute([$idUtilisateur]);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $notifications[] = [
                    'titre'   => $row['titre'] ?? '',
                    'message' => $row['message'] ?? '',
                    'temps'   => timeAgoFr($row['created_at'] ?? null),
                ];
            }
        } catch (Throwable $e) { $notifications = []; }

        jsonResponse([
            'success' => true, 'contexte' => 'accueil',
            'data' => [
                'prenom' => $prenom,
                'progression_profil' => $progression,
                'invitations_recues' => $invitationsRecues,
                'echeances' => $echeances,
                'notifications' => $notifications,
            ],
        ]);
    }

    if ($contexte === 'offre') {
        $idOffre = (int) ($_POST['id_offre'] ?? 0);
        if ($idOffre <= 0) jsonResponse(['success' => false, 'message' => 'Offre invalide.'], 400);

        $stmt = $pdo->prepare("SELECT id_entreprise FROM offres_emploi WHERE id_offre = ? LIMIT 1");
        $stmt->execute([$idOffre]);
        $idEntreprise = (int) $stmt->fetchColumn();
        if ($idEntreprise <= 0) jsonResponse(['success' => false, 'message' => 'Offre introuvable.'], 404);

        $stmt = $pdo->prepare("
            SELECT o.id_offre, o.titre, e.nom AS entreprise_nom, e.logo AS entreprise_logo
            FROM offres_emploi o
            INNER JOIN entreprises e ON e.id_entreprise = o.id_entreprise
            WHERE o.id_entreprise = ? AND o.id_offre != ?
              AND o.statut = 'active' AND o.date_limite >= CURDATE()
            ORDER BY o.date_publication DESC LIMIT 5
        ");
        $stmt->execute([$idEntreprise, $idOffre]);
        $autresOffres = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $autresOffres[] = [
                'id_offre' => (int) $row['id_offre'],
                'titre' => $row['titre'],
                'entreprise_nom' => $row['entreprise_nom'],
                'entreprise_logo' => logoUrl($row['entreprise_logo'] ?? null),
            ];
        }
        jsonResponse(['success' => true, 'contexte' => 'offre', 'data' => ['autres_offres' => $autresOffres]]);
    }

    jsonResponse(['success' => false, 'message' => 'Contexte sidebar inconnu.'], 400);
}

/*==========================================================
CRÉATION DE PUBLICATION
==========================================================*/

function actionCreatePost(PDO $pdo, int $idUtilisateur): void
{
    $contenu = trim((string) ($_POST['contenu'] ?? ''));
    $visibilite = $_POST['visibilite'] ?? 'public';
    if (!in_array($visibilite, ['public', 'connexions'], true)) $visibilite = 'public';

    $files = [];
    if (isset($_FILES['medias']) && is_array($_FILES['medias']['name'])) {
        $count = count($_FILES['medias']['name']);
        for ($i = 0; $i < $count; $i++) {
            if (($_FILES['medias']['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
            $files[] = [
                'name'     => $_FILES['medias']['name'][$i],
                'tmp_name' => $_FILES['medias']['tmp_name'][$i],
                'error'    => $_FILES['medias']['error'][$i],
                'size'     => (int) $_FILES['medias']['size'][$i],
            ];
        }
    }

    if ($contenu === '' && count($files) === 0) {
        jsonResponse(['success' => false, 'message' => 'Votre publication est vide.'], 400);
    }

    $uploadDir = __DIR__ . "/../../../uploads/publications/";
    $webDir = "uploads/publications/";
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true)) {
        jsonResponse(['success' => false, 'message' => 'Impossible de créer le dossier.'], 500);
    }

    $savedFiles = [];

    try {
        $pdo->beginTransaction();

        $typePublication = 'texte';
        $extensionsDetectees = [];
        foreach ($files as $file) $extensionsDetectees[] = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (array_intersect($extensionsDetectees, AC_VIDEO_EXTENSIONS)) $typePublication = 'video';
        elseif (array_intersect($extensionsDetectees, AC_IMAGE_EXTENSIONS)) $typePublication = 'image';
        elseif (array_intersect($extensionsDetectees, AC_DOCUMENT_EXTENSIONS)) $typePublication = 'document';

        $stmt = $pdo->prepare("
            INSERT INTO publications (id_utilisateur, contenu, type_publication, visibilite, statut)
            VALUES (?, ?, ?, ?, 'actif')
        ");
        $stmt->execute([$idUtilisateur, $contenu, $typePublication, $visibilite]);
        $idPublication = (int) $pdo->lastInsertId();

        foreach ($files as $index => $file) {
            if ($file['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Erreur lors de l\'upload.');
            $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $isImage = in_array($extension, AC_IMAGE_EXTENSIONS, true);
            $isVideo = in_array($extension, AC_VIDEO_EXTENSIONS, true);
            $isDoc   = in_array($extension, AC_DOCUMENT_EXTENSIONS, true);

            if (!$isImage && !$isVideo && !$isDoc) throw new RuntimeException('Type non autorisé : ' . $extension);

            $maxSize = $isVideo ? AC_MAX_VIDEO_SIZE : AC_MAX_FILE_SIZE;
            if ($file['size'] <= 0 || $file['size'] > $maxSize) {
                $limite = $isVideo ? '50 Mo' : '15 Mo';
                throw new RuntimeException("Fichier trop volumineux (max {$limite}).");
            }

            try { $randomName = bin2hex(random_bytes(16)); }
            catch (Throwable $e) { $randomName = uniqid('', true); }

            $fileName = $randomName . '.' . $extension;
            $destination = $uploadDir . $fileName;
            if (!move_uploaded_file($file['tmp_name'], $destination)) throw new RuntimeException('Impossible d\'enregistrer le fichier.');
            $savedFiles[] = $destination;

            $typeMedia = $isVideo ? 'video' : ($isImage ? 'image' : 'document');

            $stmt = $pdo->prepare("
                INSERT INTO medias (id_publication, nom_fichier, chemin_fichier, type_media, taille_fichier, est_principal)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$idPublication, $fileName, $webDir . $fileName, $typeMedia, $file['size'], $index === 0 ? 1 : 0]);
        }

        /*
        |------------------------------------------------------------------
        | ➕ EXTRACTION ET ENREGISTREMENT DES TAGS
        |------------------------------------------------------------------
        | On extrait les #hashtags du contenu, on insère les nouveaux tags
        | dans `tags` (sans doublons), puis on lie chaque tag à la
        | publication via `publication_tags`.
        |------------------------------------------------------------------
        */
        if ($contenu !== '') {

            $tagsExtraits = extractTags($contenu);

            if (!empty($tagsExtraits)) {

                $stmtFindTag = $pdo->prepare("
                    SELECT id_tag FROM tags WHERE slug = ? LIMIT 1
                ");

                $stmtInsertTag = $pdo->prepare("
                    INSERT INTO tags (nom_tag, slug) VALUES (?, ?)
                ");

                $stmtLinkTag = $pdo->prepare("
                    INSERT IGNORE INTO publication_tags
                        (id_publication, id_tag)
                    VALUES (?, ?)
                ");

                foreach ($tagsExtraits as $tag) {

                    $stmtFindTag->execute([$tag['slug']]);
                    $idTag = $stmtFindTag->fetchColumn();

                    if ($idTag === false) {

                        try {
                            $stmtInsertTag->execute([
                                $tag['nom_tag'],
                                $tag['slug'],
                            ]);

                            $idTag = (int) $pdo->lastInsertId();

                        } catch (PDOException $e) {

                            /* Race condition : un autre INSERT a gagné */
                            if ($e->getCode() === '23000') {
                                $stmtFindTag->execute([$tag['slug']]);
                                $idTag = $stmtFindTag->fetchColumn();
                            } else {
                                throw $e;
                            }
                        }
                    }

                    if ($idTag !== false && (int) $idTag > 0) {
                        $stmtLinkTag->execute([
                            $idPublication,
                            (int) $idTag,
                        ]);
                    }
                }
            }
        }

        $pdo->commit();

        $stmt = $pdo->prepare("
            SELECT p.*, u.nom, u.prenom, pr.titre_professionnel
            FROM publications p
            INNER JOIN utilisateurs u ON u.id_utilisateur = p.id_utilisateur
            LEFT JOIN profils pr ON pr.id_utilisateur = u.id_utilisateur
            WHERE p.id_publication = ? LIMIT 1
        ");
        $stmt->execute([$idPublication]);
        $publication = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$publication) jsonResponse(['success' => false, 'message' => 'Publication créée mais introuvable.'], 500);

        jsonResponse(['success' => true, 'message' => 'Publication créée.', 'item' => buildPublicationItem($pdo, $publication, $idUtilisateur)]);

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        foreach ($savedFiles as $f) { if (is_file($f)) @unlink($f); }
        error_log('CREATE_POST ERROR: ' . $e->getMessage());
        jsonResponse(['success' => false, 'message' => $e->getMessage()], 500);
    }
}

/*==========================================================
RÉACTION
==========================================================*/

function actionToggleReaction(PDO $pdo, int $idUtilisateur): void
{
    $idPublication = (int) ($_POST['id_publication'] ?? 0);
    $typeReaction = trim((string) ($_POST['type_reaction'] ?? 'like'));
    if ($idPublication <= 0) jsonResponse(['success' => false, 'message' => 'Publication invalide.'], 400);

    $idAuteur = getPublicationAuthorId($pdo, $idPublication);
    if ($idAuteur === null) jsonResponse(['success' => false, 'message' => 'Publication introuvable.'], 404);

    $stmt = $pdo->prepare("SELECT id_reaction FROM reactions WHERE id_publication = ? AND id_utilisateur = ? LIMIT 1");
    $stmt->execute([$idPublication, $idUtilisateur]);
    $idReaction = $stmt->fetchColumn();

    if ($idReaction !== false) {
        $pdo->prepare("DELETE FROM reactions WHERE id_reaction = ?")->execute([(int) $idReaction]);
        $active = false;
    } else {
        $pdo->beginTransaction();
        try {
            $pdo->prepare("INSERT INTO reactions (id_publication, id_utilisateur, type_reaction) VALUES (?, ?, ?)")
                ->execute([$idPublication, $idUtilisateur, $typeReaction]);
            if ($idAuteur !== $idUtilisateur) {
                createNotification($pdo, $idAuteur, $idUtilisateur,
                    'Nouvelle réaction sur votre publication',
                    nomUtilisateur($pdo, $idUtilisateur) . ' a réagi à votre publication.',
                    'reaction', 'publication', $idPublication, 'basse');
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        $active = true;
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM reactions WHERE id_publication = ?");
    $stmt->execute([$idPublication]);

    jsonResponse(['success' => true, 'active' => $active, 'nb_reactions' => (int) $stmt->fetchColumn()]);
}

/*==========================================================
COMMENTAIRES
==========================================================*/

function actionGetComments(PDO $pdo, int $idUtilisateur): void
{
    $idPublication = (int) ($_POST['id_publication'] ?? 0);
    if ($idPublication <= 0) jsonResponse(['success' => false, 'message' => 'Publication invalide.'], 400);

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
        $ids = array_map(fn($r) => (int) $r['id_utilisateur'], $rows);
        preloadPhotos($pdo, $ids);
    }

    $commentaires = [];
    foreach ($rows as $row) {
        $idCommentateur = (int) $row['id_utilisateur'];
        $commentaires[] = [
            'id_commentaire' => (int) $row['id_commentaire'],
            'id_utilisateur' => $idCommentateur,
            'auteur' => trim(($row['prenom'] ?? '') . ' ' . ($row['nom'] ?? '')),
            'photo'  => getPhoto($pdo, $idCommentateur),
            'contenu' => $row['contenu'] ?? '',
            'temps'  => timeAgoFr($row['created_at'] ?? null),
            'est_moi' => $idCommentateur === $idUtilisateur,
        ];
    }

    jsonResponse(['success' => true, 'commentaires' => $commentaires]);
}

function actionAddComment(PDO $pdo, int $idUtilisateur): void
{
    $idPublication = (int) ($_POST['id_publication'] ?? 0);
    $contenu = trim((string) ($_POST['contenu'] ?? ''));

    if ($idPublication <= 0) jsonResponse(['success' => false, 'message' => 'Publication invalide.'], 400);
    if ($contenu === '') jsonResponse(['success' => false, 'message' => 'Le commentaire est vide.'], 400);

    $idAuteur = getPublicationAuthorId($pdo, $idPublication);
    if ($idAuteur === null) jsonResponse(['success' => false, 'message' => 'Publication introuvable.'], 404);

    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO commentaires (id_publication, id_utilisateur, contenu, statut) VALUES (?, ?, ?, 'actif')")
            ->execute([$idPublication, $idUtilisateur, $contenu]);

        $idCommentaire = (int) $pdo->lastInsertId();

        if ($idAuteur !== $idUtilisateur) {
            createNotification($pdo, $idAuteur, $idUtilisateur,
                'Nouveau commentaire sur votre publication',
                nomUtilisateur($pdo, $idUtilisateur) . ' a commenté votre publication.',
                'commentaire', 'commentaire', $idCommentaire, 'normale');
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
        'photo'  => getPhoto($pdo, $idUtilisateur),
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

/*==========================================================
SUPPRESSION DE COMMENTAIRE
==========================================================*/

function actionDeleteComment(PDO $pdo, int $idUtilisateur): void
{
    $idCommentaire = (int) ($_POST['id_commentaire'] ?? 0);
    if ($idCommentaire <= 0) jsonResponse(['success' => false, 'message' => 'Commentaire invalide.'], 400);

    $stmt = $pdo->prepare("
        SELECT id_utilisateur, id_publication FROM commentaires
        WHERE id_commentaire = ? AND statut = 'actif' LIMIT 1
    ");
    $stmt->execute([$idCommentaire]);
    $commentaire = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$commentaire) jsonResponse(['success' => false, 'message' => 'Commentaire introuvable.'], 404);
    if ((int) $commentaire['id_utilisateur'] !== $idUtilisateur) {
        jsonResponse(['success' => false, 'message' => 'Vous ne pouvez pas supprimer ce commentaire.'], 403);
    }

    $stmt = $pdo->prepare("
        UPDATE commentaires SET statut = 'supprime', updated_at = NOW()
        WHERE id_commentaire = ? AND id_utilisateur = ?
    ");
    $stmt->execute([$idCommentaire, $idUtilisateur]);

    if ($stmt->rowCount() === 0) jsonResponse(['success' => false, 'message' => 'Impossible de supprimer ce commentaire.'], 500);

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM commentaires WHERE id_publication = ? AND statut = 'actif'");
    $stmt->execute([(int) $commentaire['id_publication']]);

    jsonResponse([
        'success' => true,
        'message' => 'Commentaire supprimé.',
        'id_commentaire' => $idCommentaire,
        'nb_commentaires' => (int) $stmt->fetchColumn(),
    ]);
}

/*==========================================================
PARTAGE
==========================================================*/

function actionSharePublication(PDO $pdo, int $idUtilisateur): void
{
    $idPublication = (int) ($_POST['id_publication'] ?? 0);
    $commentaire = trim((string) ($_POST['commentaire'] ?? ''));
    if ($idPublication <= 0) jsonResponse(['success' => false, 'message' => 'Publication invalide.'], 400);

    $idAuteur = getPublicationAuthorId($pdo, $idPublication);
    if ($idAuteur === null) jsonResponse(['success' => false, 'message' => 'Publication introuvable.'], 404);

    $stmt = $pdo->prepare("SELECT 1 FROM partages WHERE id_publication = ? AND id_utilisateur = ? LIMIT 1");
    $stmt->execute([$idPublication, $idUtilisateur]);
    if ($stmt->fetchColumn()) jsonResponse(['success' => false, 'message' => 'Vous avez déjà partagé cette publication.']);

    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO partages (id_publication, id_utilisateur, commentaire) VALUES (?, ?, ?)")
            ->execute([$idPublication, $idUtilisateur, $commentaire]);

        if ($idAuteur !== $idUtilisateur) {
            createNotification($pdo, $idAuteur, $idUtilisateur,
                'Votre publication a été partagée',
                nomUtilisateur($pdo, $idUtilisateur) . ' a partagé votre publication.',
                'publication', 'publication', $idPublication, 'normale');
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

/*==========================================================
CONNEXION
==========================================================*/

function actionSendConnectionRequest(PDO $pdo, int $idUtilisateur): void
{
    $destinataire = (int) ($_POST['id_utilisateur'] ?? 0);
    if ($destinataire <= 0) jsonResponse(['success' => false, 'message' => 'Utilisateur invalide.'], 400);
    if ($destinataire === $idUtilisateur) jsonResponse(['success' => false, 'message' => 'Vous ne pouvez pas vous connecter à vous-même.'], 400);

    $stmt = $pdo->prepare("SELECT 1 FROM utilisateurs WHERE id_utilisateur = ? AND statut_compte = 'actif' LIMIT 1");
    $stmt->execute([$destinataire]);
    if (!$stmt->fetchColumn()) jsonResponse(['success' => false, 'message' => 'Utilisateur introuvable.'], 404);

    $stmt = $pdo->prepare("
        SELECT id_connexion, statut FROM connexions
        WHERE (expediteur = ? AND destinataire = ?) OR (expediteur = ? AND destinataire = ?) LIMIT 1
    ");
    $stmt->execute([$idUtilisateur, $destinataire, $destinataire, $idUtilisateur]);
    $connexion = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($connexion) {
        $statut = $connexion['statut'] ?? '';
        if ($statut === 'acceptee') jsonResponse(['success' => false, 'message' => 'Vous êtes déjà connectés.']);
        if ($statut === 'en_attente') jsonResponse(['success' => false, 'message' => 'Une invitation est déjà en attente.']);
        jsonResponse(['success' => false, 'message' => 'Une demande existe déjà.']);
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO connexions (expediteur, destinataire, statut, date_demande) VALUES (?, ?, 'en_attente', NOW())")
            ->execute([$idUtilisateur, $destinataire]);
        $idConnexion = (int) $pdo->lastInsertId();

        createNotification($pdo, $destinataire, $idUtilisateur,
            'Nouvelle demande de connexion',
            nomUtilisateur($pdo, $idUtilisateur) . ' souhaite se connecter avec vous.',
            'connexion', 'connexion', $idConnexion, 'normale');
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    jsonResponse(['success' => true, 'message' => 'Invitation envoyée.']);
}

/*==========================================================
SAUVEGARDE
==========================================================*/

function actionToggleSaveOffer(PDO $pdo, int $idUtilisateur): void
{
    $idOffre = (int) ($_POST['id_offre'] ?? 0);
    if ($idOffre <= 0) jsonResponse(['success' => false, 'message' => 'Offre invalide.'], 400);

    $stmt = $pdo->prepare("SELECT 1 FROM offres_emploi WHERE id_offre = ? LIMIT 1");
    $stmt->execute([$idOffre]);
    if (!$stmt->fetchColumn()) jsonResponse(['success' => false, 'message' => 'Offre introuvable.'], 404);

    $stmt = $pdo->prepare("SELECT id_sauvegarde FROM offres_sauvegardees WHERE id_utilisateur = ? AND id_offre = ? LIMIT 1");
    $stmt->execute([$idUtilisateur, $idOffre]);
    $idSauvegarde = $stmt->fetchColumn();

    if ($idSauvegarde !== false) {
        $pdo->prepare("DELETE FROM offres_sauvegardees WHERE id_sauvegarde = ?")->execute([(int) $idSauvegarde]);
        $sauvegardee = false;
        $message = 'Offre retirée des sauvegardes.';
    } else {
        $pdo->prepare("INSERT INTO offres_sauvegardees (id_utilisateur, id_offre, type_sauvegarde) VALUES (?, ?, 'favori')")
            ->execute([$idUtilisateur, $idOffre]);
        $sauvegardee = true;
        $message = 'Offre sauvegardée.';
    }

    jsonResponse(['success' => true, 'sauvegardee' => $sauvegardee, 'message' => $message]);
}

/*==========================================================
ROUTEUR
==========================================================*/

$action = trim((string) ($_POST['action'] ?? ''));

try {
    switch ($action) {
        case 'get_feed':                actionGetFeed($pdo, $idUtilisateur); break;
        case 'get_sidebar':             actionGetSidebar($pdo, $idUtilisateur); break;
        case 'create_post':             actionCreatePost($pdo, $idUtilisateur); break;
        case 'toggle_reaction':         actionToggleReaction($pdo, $idUtilisateur); break;
        case 'get_comments':            actionGetComments($pdo, $idUtilisateur); break;
        case 'add_comment':             actionAddComment($pdo, $idUtilisateur); break;
        case 'delete_comment':          actionDeleteComment($pdo, $idUtilisateur); break;
        case 'share_publication':       actionSharePublication($pdo, $idUtilisateur); break;
        case 'send_connection_request': actionSendConnectionRequest($pdo, $idUtilisateur); break;
        case 'toggle_save_offer':       actionToggleSaveOffer($pdo, $idUtilisateur); break;

        default:
            jsonResponse(['success' => false, 'message' => 'Action inconnue.'], 400);
    }
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('ACCUEIL CANDIDAT PDO ERROR: ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Une erreur SQL est survenue.'], 500);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('ACCUEIL CANDIDAT ERROR: ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Une erreur serveur est survenue.'], 500);
}