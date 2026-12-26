<?php
require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['candidat']);
$pdo  = Database::connect();

$idUtilisateur = $user['id_utilisateur'] ?? $user['id'] ?? 0;

if (!$idUtilisateur) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Utilisateur introuvable.']);
    exit;
}

const NOTIF_PAGE_SIZE = 20;

/*==========================================================
HELPERS
==========================================================*/

function jsonResponse(array $data): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function photoUrl(?string $chemin): string
{
    return !empty($chemin) ? BASE_URL . $chemin : BASE_URL . "assets/images/default-avatar.png";
}

function timeAgoFr(string $datetime): string
{
    $ts = strtotime($datetime);
    $diff = time() - $ts;

    if ($diff < 60) return "À l'instant";
    if ($diff < 3600) return "Il y a " . floor($diff / 60) . " min";
    if ($diff < 86400 && date('Y-m-d', $ts) === date('Y-m-d')) return "Il y a " . floor($diff / 3600) . " h";

    $hier = date('Y-m-d', strtotime('-1 day'));
    if (date('Y-m-d', $ts) === $hier) return "Hier";

    if ($diff < 7 * 86400) {
        $jours = ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];
        return $jours[(int) date('w', $ts)];
    }

    $mois = ['', 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    if (date('Y', $ts) === date('Y')) {
        return date('j', $ts) . ' ' . $mois[(int) date('n', $ts)];
    }

    return date('j', $ts) . ' ' . $mois[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

function resolveEmitter(PDO $pdo, ?int $idEmetteur, string $typeNotification): array
{
    if ($typeNotification === 'systeme' || !$idEmetteur) {
        return [
            'nom'    => 'Réseau Professionnel',
            'avatar' => BASE_URL . 'assets/images/logo-icon.png',
            'type'   => 'systeme',
        ];
    }

    $stmt = $pdo->prepare("SELECT nom, prenom FROM utilisateurs WHERE id_utilisateur = ?");
    $stmt->execute([$idEmetteur]);
    $u = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$u) {
        return ['nom' => 'Utilisateur', 'avatar' => photoUrl(null), 'type' => 'utilisateur'];
    }

    $stmtPhoto = $pdo->prepare("
        SELECT chemin_fichier FROM medias_profil
        WHERE id_utilisateur = ? AND type_media = 'photo_profil' AND est_actif = 1
        ORDER BY id_media DESC LIMIT 1
    ");
    $stmtPhoto->execute([$idEmetteur]);
    $photo = $stmtPhoto->fetchColumn();

    return [
        'nom'    => trim($u['prenom'] . ' ' . $u['nom']),
        'avatar' => photoUrl($photo ?: null),
        'type'   => 'utilisateur',
        'id'     => $idEmetteur,
    ];
}

/**
 * Résolution de la cible de navigation selon reference_type.
 */
function resolveNavigation(PDO $pdo, ?string $referenceType, ?int $referenceId): ?array
{
    if (!$referenceType || !$referenceId) return null;

    switch ($referenceType) {

        case 'conversation':
            return ['type' => 'conversation', 'id' => $referenceId];

        case 'message':
            $stmt = $pdo->prepare("SELECT id_conversation FROM messages WHERE id_message = ?");
            $stmt->execute([$referenceId]);
            $idConv = $stmt->fetchColumn();
            return $idConv ? ['type' => 'conversation', 'id' => (int) $idConv] : null;

        case 'connexion':
            return ['type' => 'reseau_invitations', 'id' => null];

        case 'offre':
            return ['type' => 'offre', 'id' => $referenceId];

        case 'profil':
            return ['type' => 'profil', 'id' => $referenceId];

        case 'candidature':
            return ['type' => 'candidature', 'id' => $referenceId];

        case 'publication':
            return ['type' => 'publication', 'id' => $referenceId];

        case 'commentaire':
            $stmt = $pdo->prepare("
                SELECT id_publication FROM commentaires
                WHERE id_commentaire = ? LIMIT 1
            ");
            $stmt->execute([$referenceId]);
            $idPublication = $stmt->fetchColumn();
            return $idPublication
                ? ['type' => 'publication', 'id' => (int) $idPublication]
                : null;

        case 'entreprise':
            return ['type' => 'entreprise', 'id' => $referenceId];

        case 'document':
            return ['type' => 'document', 'id' => $referenceId];

        default:
            return null;
    }
}

/**
 * Texte de contexte (titre d'offre, nom d'entreprise, extrait publication…).
 */
function resolveContexte(PDO $pdo, ?string $referenceType, ?int $referenceId): ?string
{
    if (!$referenceType || !$referenceId) return null;

    switch ($referenceType) {

        case 'offre':
            $stmt = $pdo->prepare("SELECT titre FROM offres_emploi WHERE id_offre = ?");
            $stmt->execute([$referenceId]);
            return $stmt->fetchColumn() ?: null;

        case 'candidature':
            $stmt = $pdo->prepare("
                SELECT o.titre FROM candidatures c
                INNER JOIN offres_emploi o ON o.id_offre = c.id_offre
                WHERE c.id_candidature = ?
            ");
            $stmt->execute([$referenceId]);
            return $stmt->fetchColumn() ?: null;

        case 'entreprise':
            $stmt = $pdo->prepare("SELECT nom FROM entreprises WHERE id_entreprise = ?");
            $stmt->execute([$referenceId]);
            return $stmt->fetchColumn() ?: null;

        case 'publication':
            $stmt = $pdo->prepare("
                SELECT LEFT(contenu, 80) FROM publications
                WHERE id_publication = ? LIMIT 1
            ");
            $stmt->execute([$referenceId]);
            $extrait = $stmt->fetchColumn();
            return $extrait ? '« ' . trim((string) $extrait) . '… »' : null;

        case 'commentaire':
            $stmt = $pdo->prepare("
                SELECT LEFT(contenu, 80) FROM commentaires
                WHERE id_commentaire = ? LIMIT 1
            ");
            $stmt->execute([$referenceId]);
            $extrait = $stmt->fetchColumn();
            return $extrait ? '« ' . trim((string) $extrait) . '… »' : null;

        default:
            return null;
    }
}

/**
 * Regroupe les notifications de type reaction/commentaire sur la même publication.
 */
function aggregateNotifications(array $notifications): array
{
    $groupables = ['reaction', 'commentaire'];
    $groupes = [];
    $resultat = [];

    foreach ($notifications as $n) {
        $key = $n['type_notification'] . '_' . $n['reference_type'] . '_' . $n['reference_id'];

        if (in_array($n['type_notification'], $groupables, true) && $n['reference_id']) {

            if (!isset($groupes[$key])) {
                $groupes[$key] = $n;
                $groupes[$key]['_emetteurs'] = [$n['emetteur']];
                $groupes[$key]['_count'] = 1;
                $groupes[$key]['_ids'] = [$n['id_notification']];
                $groupes[$key]['_tous_lus'] = $n['lu'];
                $resultat[] = &$groupes[$key];
            } else {
                if (count($groupes[$key]['_emetteurs']) < 3) {
                    $groupes[$key]['_emetteurs'][] = $n['emetteur'];
                }
                $groupes[$key]['_count']++;
                $groupes[$key]['_ids'][] = $n['id_notification'];
                if (!$n['lu']) $groupes[$key]['_tous_lus'] = false;
                if (strtotime($n['created_at']) > strtotime($groupes[$key]['created_at'])) {
                    $groupes[$key]['created_at'] = $n['created_at'];
                    $groupes[$key]['time_ago'] = $n['time_ago'];
                }
            }
        } else {
            $n['_emetteurs'] = [$n['emetteur']];
            $n['_count'] = 1;
            $n['_ids'] = [$n['id_notification']];
            $n['_tous_lus'] = $n['lu'];
            $resultat[] = $n;
        }
    }

    usort($resultat, fn($a, $b) => strtotime($b['created_at']) <=> strtotime($a['created_at']));

    return $resultat;
}

/*==========================================================
POINT D'ENTRÉE — JSON uniquement
==========================================================*/
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    jsonResponse(['success' => false, 'message' => 'Méthode non autorisée. Utilisez POST.']);
}

$action = $_POST['action'] ?? '';

try {

    if ($action === 'get_notifications') {

        $offset = max(0, (int) ($_POST['offset'] ?? 0));
        $filtre = trim($_POST['filtre'] ?? 'tous');

        $sql = "
            SELECT n.id_notification, n.id_emetteur, n.titre, n.message, n.type_notification,
                   n.reference_id, n.reference_type, n.priorite, n.lu, n.created_at
            FROM notifications n
            WHERE n.id_utilisateur = ? AND n.canal = 'app'
        ";
        $params = [$idUtilisateur];

        if ($filtre === 'non_lues') {
            $sql .= " AND n.lu = 0";
        } elseif ($filtre === 'lues') {
            $sql .= " AND n.lu = 1";
        }

        $sql .= " ORDER BY n.created_at DESC LIMIT " . (NOTIF_PAGE_SIZE + 1) . " OFFSET " . $offset;

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $hasMore = count($rows) > NOTIF_PAGE_SIZE;
        $rows = array_slice($rows, 0, NOTIF_PAGE_SIZE);

        $notifications = [];
        foreach ($rows as $r) {
            $emetteur = resolveEmitter($pdo, $r['id_emetteur'] ? (int) $r['id_emetteur'] : null, $r['type_notification']);
            $referenceId = $r['reference_id'] ? (int) $r['reference_id'] : null;
            $navigation = resolveNavigation($pdo, $r['reference_type'], $referenceId);
            $contexte = resolveContexte($pdo, $r['reference_type'], $referenceId);

            $notifications[] = [
                'id_notification'  => (int) $r['id_notification'],
                'titre'            => $r['titre'],
                'message'          => $r['message'],
                'type_notification'=> $r['type_notification'],
                'reference_type'   => $r['reference_type'],
                'reference_id'     => $referenceId,
                'priorite'         => $r['priorite'],
                'lu'               => (int) $r['lu'] === 1,
                'created_at'       => $r['created_at'],
                'time_ago'         => timeAgoFr($r['created_at']),
                'emetteur'         => $emetteur,
                'navigation'       => $navigation,
                'contexte'         => $contexte,
            ];
        }

        $notifications = aggregateNotifications($notifications);

        jsonResponse([
            'success' => true,
            'notifications' => $notifications,
            'has_more' => $hasMore,
            'next_offset' => $offset + NOTIF_PAGE_SIZE,
        ]);
    }

    elseif ($action === 'get_badge') {

        $stmt = $pdo->prepare("
            SELECT
              SUM(CASE WHEN lu = 0 THEN 1 ELSE 0 END) AS non_lues,
              SUM(CASE WHEN lu = 1 THEN 1 ELSE 0 END) AS lues,
              COUNT(*) AS total
            FROM notifications
            WHERE id_utilisateur = ? AND canal = 'app'
        ");
        $stmt->execute([$idUtilisateur]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        jsonResponse([
            'success'  => true,
            'non_lues' => (int) ($row['non_lues'] ?? 0),
            'lues'     => (int) ($row['lues'] ?? 0),
            'total'    => (int) ($row['total'] ?? 0),
        ]);
    }

    elseif ($action === 'mark_read') {

        $idsRaw = $_POST['ids'] ?? '';
        $ids = array_filter(array_map('intval', explode(',', $idsRaw)));

        if (empty($ids)) {
            throw new Exception("Notification invalide.");
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("
            UPDATE notifications
            SET lu = 1, date_lecture = NOW()
            WHERE id_utilisateur = ? AND id_notification IN ($placeholders)
        ");
        $stmt->execute(array_merge([$idUtilisateur], $ids));

        jsonResponse(['success' => true]);
    }

    elseif ($action === 'mark_all_read') {

        $pdo->prepare("
            UPDATE notifications SET lu = 1, date_lecture = NOW()
            WHERE id_utilisateur = ? AND lu = 0
        ")->execute([$idUtilisateur]);

        jsonResponse(['success' => true, 'message' => 'Toutes les notifications ont été marquées comme lues.']);
    }

    elseif ($action === 'delete_notification') {

        $idsRaw = $_POST['ids'] ?? '';
        $ids = array_filter(array_map('intval', explode(',', $idsRaw)));

        if (empty($ids)) {
            throw new Exception("Notification invalide.");
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("
            DELETE FROM notifications
            WHERE id_utilisateur = ? AND id_notification IN ($placeholders)
        ");
        $stmt->execute(array_merge([$idUtilisateur], $ids));

        jsonResponse(['success' => true, 'message' => 'Notification supprimée.']);
    }

    else {
        throw new Exception("Action inconnue : " . htmlspecialchars($action));
    }

} catch (Throwable $e) {
    jsonResponse(['success' => false, 'message' => 'Erreur serveur : ' . $e->getMessage()]);
}