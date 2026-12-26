<?php
require_once __DIR__ . "/../../../config/crypto.php";
require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['recruteur']);
$pdo  = Database::connect();

$idUtilisateur = $user['id_utilisateur'] ?? $user['id'] ?? 0;

if (!$idUtilisateur) {
    die("Utilisateur introuvable.");
}

$isAjax = (
    !empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'
);

/*==========================================================
DOSSIER UPLOAD MESSAGES
==========================================================*/
$uploadDirFs  = __DIR__ . "/../../../uploads/messages/";
$uploadDirWeb = "uploads/messages/";

if (!is_dir($uploadDirFs)) {
    mkdir($uploadDirFs, 0755, true);
}

$extensionsImage    = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
$extensionsDocument = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'zip'];
$tailleMaxOctets    = 10 * 1024 * 1024; // 10 Mo

/*==========================================================
HELPERS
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

/**
 * Vérifie que l'utilisateur courant appartient bien à la conversation.
 */
function estParticipant(PDO $pdo, int $idConversation, int $idUtilisateur): bool
{
    $stmt = $pdo->prepare("
        SELECT 1 FROM participants_conversation
        WHERE id_conversation = ? AND id_utilisateur = ? AND statut = 'actif'
    ");
    $stmt->execute([$idConversation, $idUtilisateur]);
    return (bool) $stmt->fetchColumn();
}

/**
 * Vérifie qu'une connexion acceptée existe entre deux utilisateurs.
 */
function sontConnectes(PDO $pdo, int $a, int $b): bool
{
    $stmt = $pdo->prepare("
        SELECT 1 FROM connexions
        WHERE ((expediteur = ? AND destinataire = ?) OR (expediteur = ? AND destinataire = ?))
        AND statut = 'acceptee'
    ");
    $stmt->execute([$a, $b, $b, $a]);
    return (bool) $stmt->fetchColumn();
}

/**
 * Récupère les infos d'affichage (nom, photo, sous-titre) d'une conversation
 * du point de vue de l'utilisateur connecté.
 */
function getConversationDisplayInfo(PDO $pdo, array $conv, int $idUtilisateur): array
{
    if ($conv['type_conversation'] === 'groupe') {
        return [
            'nom'   => $conv['nom_groupe'] ?: 'Groupe',
            'photo' => photoProfilUrl($conv['photo_groupe'] ?: null),
        ];
    }

    $stmt = $pdo->prepare("
        SELECT u.id_utilisateur, u.nom, u.prenom
        FROM participants_conversation pc
        INNER JOIN utilisateurs u ON u.id_utilisateur = pc.id_utilisateur
        WHERE pc.id_conversation = ? AND pc.id_utilisateur != ? AND pc.statut = 'actif'
        LIMIT 1
    ");
    $stmt->execute([$conv['id_conversation'], $idUtilisateur]);
    $autre = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$autre) {
        return ['nom' => 'Utilisateur', 'photo' => photoProfilUrl(null)];
    }

    $stmtPhoto = $pdo->prepare("
        SELECT chemin_fichier FROM medias_profil
        WHERE id_utilisateur = ? AND type_media = 'photo_profil' AND est_actif = 1
        ORDER BY id_media DESC LIMIT 1
    ");
    $stmtPhoto->execute([$autre['id_utilisateur']]);
    $photo = $stmtPhoto->fetchColumn();

    return [
        'nom'            => trim($autre['prenom'] . ' ' . $autre['nom']),
        'photo'          => photoProfilUrl($photo ?: null),
        'id_utilisateur' => (int) $autre['id_utilisateur'],
    ];
}

/**
 * Retourne le nom affiché d'un utilisateur (pour les notifications).
 */
function nomUtilisateur(PDO $pdo, int $idUtilisateur): string
{
    try {
        $stmt = $pdo->prepare("
            SELECT prenom, nom
            FROM utilisateurs
            WHERE id_utilisateur = ?
            LIMIT 1
        ");
        $stmt->execute([$idUtilisateur]);
        $u = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$u) {
            return 'Un utilisateur';
        }

        $nom = trim(
            ($u['prenom'] ?? '') . ' ' . ($u['nom'] ?? '')
        );

        return $nom !== '' ? $nom : 'Un utilisateur';

    } catch (Throwable $e) {
        return 'Un utilisateur';
    }
}

/**
 * Insère une notification côté PHP.
 */
function createNotification(
    PDO $pdo,
    int $idDestinataire,
    int $idEmetteur,
    string $titre,
    string $message,
    string $typeNotification,
    string $referenceType,
    int $referenceId,
    string $priorite = 'normale'
): void {
    if (
        $idDestinataire <= 0 ||
        $idEmetteur <= 0 ||
        $idDestinataire === $idEmetteur
    ) {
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
        $idDestinataire,
        $idEmetteur,
        $titre,
        $message,
        $typeNotification,
        $referenceId,
        $referenceType,
        $priorite,
    ]);
}

/**
 * Retourne les IDs des autres participants actifs d'une conversation
 * (hors utilisateur donné).
 */
function getAutresParticipants(
    PDO $pdo,
    int $idConversation,
    int $idUtilisateur
): array {
    $stmt = $pdo->prepare("
        SELECT id_utilisateur
        FROM participants_conversation
        WHERE id_conversation = ?
          AND id_utilisateur != ?
          AND statut = 'actif'
    ");
    $stmt->execute([$idConversation, $idUtilisateur]);

    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/*==========================================================
TRAITEMENT DES ACTIONS (POST)
==========================================================*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    try {

        /*======================================================
        RECHERCHE (utilisateurs + groupes)
        ======================================================*/
        if ($action === 'search') {

            $q = trim($_POST['q'] ?? '');
            $resultats = [];

            if (mb_strlen($q) >= 1) {
                $like = '%' . $q . '%';

                // Utilisateurs (hors soi-même)
                $stmt = $pdo->prepare("
                    SELECT id_utilisateur, nom, prenom, type_utilisateur
                    FROM utilisateurs
                    WHERE id_utilisateur != ?
                      AND (nom LIKE ? OR prenom LIKE ? OR CONCAT(prenom,' ',nom) LIKE ?)
                    LIMIT 8
                ");
                $stmt->execute([$idUtilisateur, $like, $like, $like]);

                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $u) {
                    $stmtPhoto = $pdo->prepare("
                        SELECT chemin_fichier FROM medias_profil
                        WHERE id_utilisateur = ? AND type_media = 'photo_profil' AND est_actif = 1
                        ORDER BY id_media DESC LIMIT 1
                    ");
                    $stmtPhoto->execute([$u['id_utilisateur']]);
                    $photo = $stmtPhoto->fetchColumn();

                    $resultats[] = [
                        'type'  => 'user',
                        'id'    => (int) $u['id_utilisateur'],
                        'nom'   => trim($u['prenom'] . ' ' . $u['nom']),
                        'photo' => photoProfilUrl($photo ?: null),
                        'sous_titre' => ucfirst($u['type_utilisateur']),
                    ];
                }

                // Groupes dont je fais partie
                $stmt = $pdo->prepare("
                    SELECT c.id_conversation, c.nom_groupe, c.photo_groupe
                    FROM conversations c
                    INNER JOIN participants_conversation pc ON pc.id_conversation = c.id_conversation
                    WHERE pc.id_utilisateur = ? AND pc.statut = 'actif'
                      AND c.type_conversation = 'groupe'
                      AND c.nom_groupe LIKE ?
                    LIMIT 5
                ");
                $stmt->execute([$idUtilisateur, $like]);

                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $g) {
                    $resultats[] = [
                        'type'  => 'conversation',
                        'id'    => (int) $g['id_conversation'],
                        'nom'   => $g['nom_groupe'],
                        'photo' => photoProfilUrl($g['photo_groupe'] ?: null),
                        'sous_titre' => 'Groupe',
                    ];
                }
            }

            jsonResponse(['success' => true, 'resultats' => $resultats]);
        }

        /*======================================================
        LISTE DES CONVERSATIONS
        ======================================================*/
        elseif ($action === 'get_conversations') {

            $stmt = $pdo->prepare("
                SELECT c.id_conversation, c.type_conversation, c.nom_groupe, c.photo_groupe
                FROM conversations c
                INNER JOIN participants_conversation pc ON pc.id_conversation = c.id_conversation
                WHERE pc.id_utilisateur = ? AND pc.statut = 'actif'
            ");
            $stmt->execute([$idUtilisateur]);
            $conversations = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $liste = [];

            foreach ($conversations as $conv) {
                $idConv = (int) $conv['id_conversation'];

                $stmtDernier = $pdo->prepare("
                    SELECT contenu, type_message, created_at, id_expediteur
                    FROM messages
                    WHERE id_conversation = ? AND statut != 'supprime'
                    ORDER BY id_message DESC LIMIT 1
                ");
                $stmtDernier->execute([$idConv]);
                $dernier = $stmtDernier->fetch(PDO::FETCH_ASSOC);

                $stmtNonLus = $pdo->prepare("
                    SELECT COUNT(*) FROM messages
                    WHERE id_conversation = ? AND id_expediteur != ? AND est_lu = 0 AND statut != 'supprime'
                ");
                $stmtNonLus->execute([$idConv, $idUtilisateur]);
                $nonLus = (int) $stmtNonLus->fetchColumn();

                $info = getConversationDisplayInfo($pdo, $conv, $idUtilisateur);

                $apercu = 'Aucun message';
                if ($dernier) {
                    if ($dernier['type_message'] === 'image') {
                        $apercu = '📷 Photo';
                    } elseif ($dernier['type_message'] === 'document') {
                        $apercu = '📄 Document';
                    } elseif ($dernier['type_message'] === 'systeme') {
                        $apercu = dechiffrerMessage($dernier['contenu']);
                    } else {
                        $apercu = dechiffrerMessage($dernier['contenu']) ?: 'Message';
                    }
                }

                $liste[] = [
                    'id_conversation' => $idConv,
                    'type'            => $conv['type_conversation'],
                    'nom'             => $info['nom'],
                    'photo'           => $info['photo'],
                    'dernier_message' => mb_strimwidth($apercu, 0, 60, '…'),
                    'heure'           => $dernier ? date('H:i', strtotime($dernier['created_at'])) : '',
                    'timestamp'       => $dernier ? strtotime($dernier['created_at']) : 0,
                    'non_lus'         => $nonLus,
                ];
            }

            usort($liste, fn($a, $b) => $b['timestamp'] <=> $a['timestamp']);

            jsonResponse(['success' => true, 'conversations' => $liste]);
        }

        /*======================================================
        DÉTAIL D'UNE CONVERSATION (messages + infos)
        ======================================================*/
        elseif ($action === 'get_conversation') {

            $idConv = (int) ($_POST['id_conversation'] ?? 0);

                 if (!estParticipant($pdo, $idConv, $idUtilisateur)) {
                throw new Exception("Accès refusé à cette conversation.");
            }

            /* Vérifier que l'utilisateur n'est pas banni */
            $stmtBan = $pdo->prepare("
                SELECT statut FROM participants_conversation
                WHERE id_conversation = ? AND id_utilisateur = ?
            ");
            $stmtBan->execute([$idConv, $idUtilisateur]);
            $statutMembre = $stmtBan->fetchColumn();

            if ($statutMembre === 'banni') {
                throw new Exception("Vous avez été banni de ce groupe.");
            }
            $stmtConv = $pdo->prepare("SELECT * FROM conversations WHERE id_conversation = ?");
            $stmtConv->execute([$idConv]);
            $conv = $stmtConv->fetch(PDO::FETCH_ASSOC);

            if (!$conv) {
                throw new Exception("Conversation introuvable.");
            }

            // Marquer comme lus les messages reçus non lus
            $pdo->prepare("
                UPDATE messages
                SET est_lu = 1, statut = 'lu', date_lecture = NOW()
                WHERE id_conversation = ? AND id_expediteur != ? AND est_lu = 0
            ")->execute([$idConv, $idUtilisateur]);

            // Messages (avec info du parent pour les réponses)
            $stmtMsg = $pdo->prepare("
                SELECT
                    m.id_message, m.id_expediteur, m.contenu, m.type_message, m.statut,
                    m.est_lu, m.created_at, m.reply_to_id,
                    u.nom, u.prenom,
                    p.contenu       AS parent_contenu,
                    p.type_message  AS parent_type_message,
                    p.statut        AS parent_statut,
                    pu.nom          AS parent_nom,
                    pu.prenom       AS parent_prenom
                FROM messages m
                INNER JOIN utilisateurs u ON u.id_utilisateur = m.id_expediteur
                LEFT JOIN messages p      ON p.id_message = m.reply_to_id
                LEFT JOIN utilisateurs pu ON pu.id_utilisateur = p.id_expediteur
                WHERE m.id_conversation = ?
                ORDER BY m.id_message ASC
            ");
            $stmtMsg->execute([$idConv]);
            $messagesBruts = $stmtMsg->fetchAll(PDO::FETCH_ASSOC);

            $messages = [];
            foreach ($messagesBruts as $m) {
                $media = null;

                if (in_array($m['type_message'], ['image', 'document'], true) && $m['statut'] !== 'supprime') {
                    $stmtMedia = $pdo->prepare("
                        SELECT nom_fichier, chemin_fichier, type_media, taille_fichier
                        FROM medias_messages
                        WHERE id_message = ? LIMIT 1
                    ");
                    $stmtMedia->execute([$m['id_message']]);
                    $mediaRow = $stmtMedia->fetch(PDO::FETCH_ASSOC);

                    if ($mediaRow) {
                        $media = [
                            'nom'    => $mediaRow['nom_fichier'],
                            'url'    => BASE_URL . $mediaRow['chemin_fichier'],
                            'type'   => $mediaRow['type_media'],
                            'taille' => (int) $mediaRow['taille_fichier'],
                        ];
                    }
                }

                // Aperçu du message parent (pour le bloc de citation)
                $parentContent = null;
                $parentAuthor  = null;

                if (!empty($m['reply_to_id']) && $m['parent_statut'] !== null) {
                    if ($m['parent_statut'] === 'supprime') {
                        $parentContent = 'Message supprimé';
                    } elseif ($m['parent_type_message'] === 'image') {
                        $parentContent = '📷 Photo';
                    } elseif ($m['parent_type_message'] === 'document') {
                        $parentContent = '📄 Document';
                    } else {
                        $parentContent = dechiffrerMessage($m['parent_contenu']);
                    }
                    $parentAuthor = trim($m['parent_prenom'] . ' ' . $m['parent_nom']);
                }

                $messages[] = [
                    'id_message'    => (int) $m['id_message'],
                    'id_expediteur' => (int) $m['id_expediteur'],
                    'est_moi'       => (int) $m['id_expediteur'] === (int) $idUtilisateur,
                    'auteur'        => trim($m['prenom'] . ' ' . $m['nom']),
                    'contenu'       => $m['statut'] === 'supprime' ? null : dechiffrerMessage($m['contenu']),
                    'type_message'  => $m['type_message'],
                    'statut'        => $m['statut'],
                    'supprime'      => $m['statut'] === 'supprime',
                    'heure'         => date('H:i', strtotime($m['created_at'])),
                    'date_complete' => date('d/m/Y H:i', strtotime($m['created_at'])),
                    'media'         => $media,
                    'reply_to_id'             => $m['reply_to_id'] ? (int) $m['reply_to_id'] : null,
                    'parent_message_content'  => $parentContent,
                    'parent_message_author'   => $parentAuthor,
                ];
            }
                         /* Récupérer le message épinglé s'il existe */
            $messageEpingle = null;

            if ($conv['type_conversation'] === 'groupe') {
                $stmtEpingle = $pdo->prepare("
                    SELECT m.id_message, m.contenu, m.type_message, m.created_at,
                           u.nom, u.prenom
                    FROM messages m
                    INNER JOIN utilisateurs u ON u.id_utilisateur = m.id_expediteur
                    WHERE m.id_conversation = ? AND m.epingle = 1
                    ORDER BY m.epingle_at DESC
                    LIMIT 1
                ");
                $stmtEpingle->execute([$idConv]);
                $ep = $stmtEpingle->fetch(PDO::FETCH_ASSOC);

                if ($ep) {
                    $contenuEpingle = $ep['type_message'] === 'image'
                        ? '📷 Photo'
                        : ($ep['type_message'] === 'document'
                            ? '📄 Document'
                            : dechiffrerMessage($ep['contenu']));

                    $messageEpingle = [
                        'id_message'   => (int) $ep['id_message'],
                        'contenu'      => $contenuEpingle ?: '',
                        'auteur'       => trim($ep['prenom'] . ' ' . $ep['nom']),
                        'created_at'   => $ep['created_at'],
                    ];
                }
            }
            // Infos correspondant / groupe
            if ($conv['type_conversation'] === 'groupe') {

                $stmtMembres = $pdo->prepare("
                    SELECT u.id_utilisateur, u.nom, u.prenom, pc.role
                    FROM participants_conversation pc
                    INNER JOIN utilisateurs u ON u.id_utilisateur = pc.id_utilisateur
                    WHERE pc.id_conversation = ? AND pc.statut = 'actif'
                ");
                $stmtMembres->execute([$idConv]);
                $membresBruts = $stmtMembres->fetchAll(PDO::FETCH_ASSOC);

                $membres = [];
                foreach ($membresBruts as $mb) {
                    $stmtPhoto = $pdo->prepare("
                        SELECT chemin_fichier FROM medias_profil
                        WHERE id_utilisateur = ? AND type_media = 'photo_profil' AND est_actif = 1
                        ORDER BY id_media DESC LIMIT 1
                    ");
                    $stmtPhoto->execute([$mb['id_utilisateur']]);
                    $photo = $stmtPhoto->fetchColumn();

                    $membres[] = [
                        'id'    => (int) $mb['id_utilisateur'],
                        'nom'   => trim($mb['prenom'] . ' ' . $mb['nom']),
                        'photo' => photoProfilUrl($photo ?: null),
                        'role'  => $mb['role'],
                    ];
                }

                $infosCorrespondant = [
                    'type'        => 'groupe',
                    'nom'         => $conv['nom_groupe'],
                    'photo'       => photoProfilUrl($conv['photo_groupe'] ?: null),
                    'description' => $conv['description'],
                    'nb_membres'  => count($membres),
                    'membres'     => $membres,
                ];

                $entete = [
                    'nom'   => $conv['nom_groupe'] ?: 'Groupe',
                    'photo' => photoProfilUrl($conv['photo_groupe'] ?: null),
                    'sous_titre' => count($membres) . ' membres',
                ];

            } else {

                $stmtAutre = $pdo->prepare("
                    SELECT u.id_utilisateur, u.nom, u.prenom,
                           p.titre_professionnel, p.statut_professionnel,
                           a.province, a.commune
                    FROM participants_conversation pc
                    INNER JOIN utilisateurs u ON u.id_utilisateur = pc.id_utilisateur
                    LEFT JOIN profils p ON p.id_utilisateur = u.id_utilisateur
                    LEFT JOIN adresses a ON a.id_utilisateur = u.id_utilisateur
                    WHERE pc.id_conversation = ? AND pc.id_utilisateur != ? AND pc.statut = 'actif'
                    LIMIT 1
                ");
                $stmtAutre->execute([$idConv, $idUtilisateur]);
                $autre = $stmtAutre->fetch(PDO::FETCH_ASSOC);

                $stmtPhoto = $pdo->prepare("
                    SELECT chemin_fichier FROM medias_profil
                    WHERE id_utilisateur = ? AND type_media = 'photo_profil' AND est_actif = 1
                    ORDER BY id_media DESC LIMIT 1
                ");
                $stmtPhoto->execute([$autre['id_utilisateur'] ?? 0]);
                $photo = $stmtPhoto->fetchColumn();

                $infosCorrespondant = [
                    'type'      => 'prive',
                    'nom'       => trim(($autre['prenom'] ?? '') . ' ' . ($autre['nom'] ?? '')),
                    'photo'     => photoProfilUrl($photo ?: null),
                    'titre'     => $autre['titre_professionnel'] ?? '',
                    'statut_professionnel' => $autre['statut_professionnel'] ?? '',
                    'province'  => $autre['province'] ?? '',
                    'commune'   => $autre['commune'] ?? '',
                ];

                $entete = [
                    'nom'   => $infosCorrespondant['nom'],
                    'photo' => $infosCorrespondant['photo'],
                    'sous_titre' => $infosCorrespondant['titre'] ?: '',
                ];
            }

                    jsonResponse([
                'success' => true,
                'id_conversation' => $idConv,
                'type' => $conv['type_conversation'],
                'entete' => $entete,
                'messages' => $messages,
                'message_epingle' => $messageEpingle,
                'infos_correspondant' => $infosCorrespondant,
                'invite_token'  => $conv['invite_token'] ?? null,
                'invite_active' => isset($conv['invite_active']) ? (int) $conv['invite_active'] : 1,
                'mon_role' => $conv['type_conversation'] === 'groupe' && $statutMembre === 'actif'
                    ? (function() use ($pdo, $idConv, $idUtilisateur) {
                        $s = $pdo->prepare("SELECT role FROM participants_conversation WHERE id_conversation = ? AND id_utilisateur = ? LIMIT 1");
                        $s->execute([$idConv, $idUtilisateur]);
                        return $s->fetchColumn() ?: 'membre';
                    })()
                    : null,
            ]);
        }

        /*======================================================
        DÉMARRER (OU RÉCUPÉRER) UNE CONVERSATION PRIVÉE
        ======================================================*/
        elseif ($action === 'start_conversation') {

            $idCible = (int) ($_POST['id_utilisateur'] ?? 0);

            if ($idCible <= 0 || $idCible === (int) $idUtilisateur) {
                throw new Exception("Utilisateur invalide.");
            }

            if (!sontConnectes($pdo, (int) $idUtilisateur, $idCible)) {
                throw new Exception("Vous devez être connectés pour discuter avec cette personne.");
            }

            // Chercher une conversation privée existante entre les 2
            $stmt = $pdo->prepare("
                SELECT pc1.id_conversation
                FROM participants_conversation pc1
                INNER JOIN participants_conversation pc2
                    ON pc1.id_conversation = pc2.id_conversation
                INNER JOIN conversations c
                    ON c.id_conversation = pc1.id_conversation
                WHERE c.type_conversation = 'privee'
                  AND pc1.id_utilisateur = ? AND pc1.statut = 'actif'
                  AND pc2.id_utilisateur = ? AND pc2.statut = 'actif'
                LIMIT 1
            ");
            $stmt->execute([$idUtilisateur, $idCible]);
            $idConv = $stmt->fetchColumn();

            if (!$idConv) {
                $pdo->beginTransaction();

                $pdo->prepare("
                    INSERT INTO conversations (type_conversation, id_createur, statut)
                    VALUES ('privee', ?, 'actif')
                ")->execute([$idUtilisateur]);

                $idConv = (int) $pdo->lastInsertId();

                $pdo->prepare("
                    INSERT INTO participants_conversation (id_conversation, id_utilisateur, role, statut)
                    VALUES (?, ?, 'membre', 'actif')
                ")->execute([$idConv, $idUtilisateur]);

                $pdo->prepare("
                    INSERT INTO participants_conversation (id_conversation, id_utilisateur, role, statut)
                    VALUES (?, ?, 'membre', 'actif')
                ")->execute([$idConv, $idCible]);

                $pdo->commit();
            }

            jsonResponse(['success' => true, 'id_conversation' => (int) $idConv]);
        }

        /*======================================================
        ENVOI D'UN MESSAGE (texte, image ou document)
        ======================================================*/
        elseif ($action === 'send_message') {

            $idConv    = (int) ($_POST['id_conversation'] ?? 0);
            $contenu   = trim($_POST['contenu'] ?? '');
            $replyToId = !empty($_POST['reply_to_id']) ? (int) $_POST['reply_to_id'] : null;

                  /* Vérifier que l'utilisateur est actif (pas banni, pas quitté) */
            $stmtCheck = $pdo->prepare("
                SELECT statut FROM participants_conversation
                WHERE id_conversation = ? AND id_utilisateur = ?
            ");
            $stmtCheck->execute([$idConv, $idUtilisateur]);
            $statutMembre = $stmtCheck->fetchColumn();

            if ($statutMembre === false) {
                throw new Exception("Vous ne faites pas partie de cette conversation.");
            }

            if ($statutMembre === 'banni') {
                throw new Exception("Vous avez été banni de ce groupe.");
            }

            if ($statutMembre !== 'actif') {
                throw new Exception("Vous ne pouvez plus participer à cette conversation.");
            }

            // Le message parent doit exister, appartenir à la même conversation,
            // et ne pas être supprimé — sinon on ignore silencieusement la réponse.
            if ($replyToId) {
                $stmtParent = $pdo->prepare("
                    SELECT id_message FROM messages
                    WHERE id_message = ? AND id_conversation = ? AND statut != 'supprime'
                ");
                $stmtParent->execute([$replyToId, $idConv]);
                if (!$stmtParent->fetchColumn()) {
                    $replyToId = null;
                }
            }

            $typeMessage = 'texte';
            $cheminWeb   = null;
            $nomFichier  = null;
            $tailleFichier = null;

            if (!empty($_FILES['fichier']) && $_FILES['fichier']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['fichier'];
                $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

                if ($file['size'] > $tailleMaxOctets) {
                    throw new Exception("Le fichier dépasse la taille maximale de 10 Mo.");
                }

                if (in_array($ext, $extensionsImage, true)) {
                    $typeMessage = 'image';
                } elseif (in_array($ext, $extensionsDocument, true)) {
                    $typeMessage = 'document';
                } else {
                    throw new Exception("Type de fichier non autorisé.");
                }

                $nomFichier = "msg_" . $idUtilisateur . "_" . uniqid() . "." . $ext;
                $cheminFs   = $uploadDirFs . $nomFichier;
                $cheminWeb  = $uploadDirWeb . $nomFichier;
                $tailleFichier = $file['size'];

                if (!move_uploaded_file($file['tmp_name'], $cheminFs)) {
                    throw new Exception("Erreur lors de l'enregistrement du fichier.");
                }
            }

            if ($typeMessage === 'texte' && $contenu === '') {
                throw new Exception("Le message ne peut pas être vide.");
            }

            $pdo->beginTransaction();

            $contenuChiffre = chiffrerMessage($contenu !== '' ? $contenu : null);

            $pdo->prepare("
                INSERT INTO messages (id_conversation, id_expediteur, contenu, type_message, statut, est_lu, reply_to_id)
                VALUES (?, ?, ?, ?, 'envoye', 0, ?)
            ")->execute([$idConv, $idUtilisateur, $contenuChiffre, $typeMessage, $replyToId]);

            $idMessage = (int) $pdo->lastInsertId();

            if ($cheminWeb) {
                $pdo->prepare("
                    INSERT INTO medias_messages (id_message, nom_fichier, chemin_fichier, type_media, taille_fichier)
                    VALUES (?, ?, ?, ?, ?)
                ")->execute([
                    $idMessage,
                    $nomFichier,
                    $cheminWeb,
                    $typeMessage === 'image' ? 'image' : 'document',
                    $tailleFichier,
                ]);
            }

            /*
            |------------------------------------------------------------------
            | Notifications aux autres participants
            |------------------------------------------------------------------
            */

            $autresParticipants = getAutresParticipants(
                $pdo,
                $idConv,
                (int) $idUtilisateur
            );

            if (!empty($autresParticipants)) {

                $stmtConvInfo = $pdo->prepare("
                    SELECT type_conversation, nom_groupe
                    FROM conversations
                    WHERE id_conversation = ?
                    LIMIT 1
                ");
                $stmtConvInfo->execute([$idConv]);
                $convInfo = $stmtConvInfo->fetch(PDO::FETCH_ASSOC) ?: [
                    'type_conversation' => 'privee',
                    'nom_groupe'        => null,
                ];

                $nomExpediteur = nomUtilisateur($pdo, (int) $idUtilisateur);

                if ($convInfo['type_conversation'] === 'groupe') {
                    $nomGroupe = trim((string) ($convInfo['nom_groupe'] ?? ''));
                    $titre = $nomGroupe !== ''
                        ? 'Nouveau message dans "' . $nomGroupe . '"'
                        : 'Nouveau message dans un groupe';
                } else {
                    $titre = 'Nouveau message';
                }

                if ($typeMessage === 'texte') {
                    $apercu = mb_strimwidth($contenu, 0, 60, '…');
                    $message = $nomExpediteur . ' : ' . $apercu;
                } else {
                    $message = $nomExpediteur . ' vous a envoyé un message.';
                }

                foreach ($autresParticipants as $idDestinataire) {
                    createNotification(
                        $pdo,
                        (int) $idDestinataire,
                        (int) $idUtilisateur,
                        $titre,
                        $message,
                        'message',
                        'conversation',
                        $idConv,
                        'normale'
                    );
                }
            }

            $pdo->commit();

            jsonResponse([
                'success'    => true,
                'id_message' => $idMessage,
                'heure'      => date('H:i'),
            ]);
        }
                /*======================================================
        CRÉER UN GROUPE
        ======================================================*/
        elseif ($action === 'create_group') {

            $nomGroupe = trim($_POST['nom_groupe'] ?? '');
            $membres   = $_POST['membres'] ?? [];
            $photoWeb  = null;

            if (mb_strlen($nomGroupe) < 2) {
                throw new Exception("Le nom du groupe est trop court.");
            }

            if (!is_array($membres) || count($membres) < 1) {
                throw new Exception("Ajoutez au moins un autre membre.");
            }

            // Nettoyage + filtre
            $membres = array_values(array_unique(array_filter(
                array_map('intval', $membres),
                function ($id) use ($idUtilisateur) {
                    return $id > 0 && $id !== (int) $idUtilisateur;
                }
            )));

            if (empty($membres)) {
                throw new Exception("Aucun membre valide sélectionné.");
            }

            // Vérifier que tous les membres sont des connexions acceptées
            foreach ($membres as $idMembre) {
                if (!sontConnectes($pdo, (int) $idUtilisateur, $idMembre)) {
                    throw new Exception("Vous devez être connecté à tous les membres.");
                }
            }

            // Upload photo du groupe (optionnel)
            if (!empty($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['photo'];
                $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

                if (!in_array($ext, $extensionsImage, true)) {
                    throw new Exception("Format d'image non autorisé.");
                }

                if ($file['size'] > $tailleMaxOctets) {
                    throw new Exception("Image trop volumineuse (max 10 Mo).");
                }

                $nomFichier = "group_" . uniqid() . "." . $ext;
                $cheminFs   = $uploadDirFs . $nomFichier;
                $cheminWeb  = $uploadDirWeb . $nomFichier;

                if (!move_uploaded_file($file['tmp_name'], $cheminFs)) {
                    throw new Exception("Erreur lors de l'enregistrement de l'image.");
                }

                $photoWeb = $cheminWeb;
            }

            $pdo->beginTransaction();

            try {
                // Créer la conversation
                $pdo->prepare("
                    INSERT INTO conversations (type_conversation, nom_groupe, photo_groupe, id_createur, statut)
                    VALUES ('groupe', ?, ?, ?, 'actif')
                ")->execute([$nomGroupe, $photoWeb, $idUtilisateur]);

                $idConv = (int) $pdo->lastInsertId();

                // Ajouter le créateur comme admin
                $pdo->prepare("
                    INSERT INTO participants_conversation (id_conversation, id_utilisateur, role, statut)
                    VALUES (?, ?, 'admin', 'actif')
                ")->execute([$idConv, $idUtilisateur]);

                // Ajouter les autres membres
                $stmtMembre = $pdo->prepare("
                    INSERT INTO participants_conversation (id_conversation, id_utilisateur, role, statut)
                    VALUES (?, ?, 'membre', 'actif')
                ");

                foreach ($membres as $idMembre) {
                    $stmtMembre->execute([$idConv, $idMembre]);
                }

                // Message système
                $nomCreateur = nomUtilisateur($pdo, (int) $idUtilisateur);
                $contenuSysteme = $nomCreateur . ' a créé le groupe "' . $nomGroupe . '".';

                $pdo->prepare("
                    INSERT INTO messages (id_conversation, id_expediteur, contenu, type_message, statut, est_lu)
                    VALUES (?, ?, ?, 'systeme', 'envoye', 0)
                ")->execute([$idConv, $idUtilisateur, chiffrerMessage($contenuSysteme)]);

                // Notifier les membres
                foreach ($membres as $idMembre) {
                    createNotification(
                        $pdo,
                        $idMembre,
                        $idUtilisateur,
                        'Nouveau groupe',
                        $nomCreateur . ' vous a ajouté au groupe "' . $nomGroupe . '".',
                        'message',
                        'conversation',
                        $idConv,
                        'normale'
                    );
                }

                $pdo->commit();

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }

            jsonResponse(['success' => true, 'id_conversation' => $idConv]);
        }

        /*======================================================
        METTRE À JOUR UN GROUPE (nom + photo)
        ======================================================*/
        elseif ($action === 'update_group') {

            $idConv    = (int) ($_POST['id_conversation'] ?? 0);
            $nomGroupe = trim($_POST['nom_groupe'] ?? '');

            if (!estParticipant($pdo, $idConv, $idUtilisateur)) {
                throw new Exception("Accès refusé.");
            }

            // Vérifier que l'utilisateur est admin
            $stmt = $pdo->prepare("
                SELECT role FROM participants_conversation
                WHERE id_conversation = ? AND id_utilisateur = ? AND statut = 'actif'
            ");
            $stmt->execute([$idConv, $idUtilisateur]);
            $role = $stmt->fetchColumn();

            if ($role !== 'admin') {
                throw new Exception("Seul un administrateur peut modifier le groupe.");
            }

            if (mb_strlen($nomGroupe) < 2) {
                throw new Exception("Le nom du groupe est trop court.");
            }

            $photoWeb = null;

            if (!empty($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['photo'];
                $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

                if (!in_array($ext, $extensionsImage, true)) {
                    throw new Exception("Format d'image non autorisé.");
                }

                if ($file['size'] > $tailleMaxOctets) {
                    throw new Exception("Image trop volumineuse (max 10 Mo).");
                }

                $nomFichier = "group_" . uniqid() . "." . $ext;
                $cheminFs   = $uploadDirFs . $nomFichier;
                $cheminWeb  = $uploadDirWeb . $nomFichier;

                if (!move_uploaded_file($file['tmp_name'], $cheminFs)) {
                    throw new Exception("Erreur lors de l'enregistrement de l'image.");
                }

                $photoWeb = $cheminWeb;
            }

            if ($photoWeb) {
                $pdo->prepare("
                    UPDATE conversations
                    SET nom_groupe = ?, photo_groupe = ?
                    WHERE id_conversation = ?
                ")->execute([$nomGroupe, $photoWeb, $idConv]);
            } else {
                $pdo->prepare("
                    UPDATE conversations
                    SET nom_groupe = ?
                    WHERE id_conversation = ?
                ")->execute([$nomGroupe, $idConv]);
            }

            // Message système
            $nomModifieur = nomUtilisateur($pdo, (int) $idUtilisateur);
            $contenuSysteme = $nomModifieur . ' a modifié les informations du groupe.';

            $pdo->prepare("
                INSERT INTO messages (id_conversation, id_expediteur, contenu, type_message, statut, est_lu)
                VALUES (?, ?, ?, 'systeme', 'envoye', 0)
            ")->execute([$idConv, $idUtilisateur, chiffrerMessage($contenuSysteme)]);

            jsonResponse(['success' => true]);
        }

        /*======================================================
        AJOUTER DES MEMBRES À UN GROUPE
        ======================================================*/
        elseif ($action === 'add_group_members') {

            $idConv  = (int) ($_POST['id_conversation'] ?? 0);
            $membres = $_POST['membres'] ?? [];

            if (!estParticipant($pdo, $idConv, $idUtilisateur)) {
                throw new Exception("Accès refusé.");
            }

            // Vérifier admin
            $stmt = $pdo->prepare("
                SELECT role FROM participants_conversation
                WHERE id_conversation = ? AND id_utilisateur = ? AND statut = 'actif'
            ");
            $stmt->execute([$idConv, $idUtilisateur]);
            if ($stmt->fetchColumn() !== 'admin') {
                throw new Exception("Seul un administrateur peut ajouter des membres.");
            }

            if (!is_array($membres) || count($membres) < 1) {
                throw new Exception("Aucun membre sélectionné.");
            }

            $membres = array_values(array_unique(array_filter(
                array_map('intval', $membres),
                function ($id) use ($idUtilisateur) {
                    return $id > 0 && $id !== (int) $idUtilisateur;
                }
            )));

            // Filtrer les membres déjà présents
            $stmtDejaPresent = $pdo->prepare("
                SELECT 1 FROM participants_conversation
                WHERE id_conversation = ? AND id_utilisateur = ? AND statut = 'actif'
            ");

            $nouveauxMembres = [];
            foreach ($membres as $idMembre) {
                $stmtDejaPresent->execute([$idConv, $idMembre]);
                if ($stmtDejaPresent->fetchColumn()) continue;

                if (!sontConnectes($pdo, (int) $idUtilisateur, $idMembre)) continue;

                $nouveauxMembres[] = $idMembre;
            }

            if (empty($nouveauxMembres)) {
                throw new Exception("Aucun nouveau membre à ajouter.");
            }

            $pdo->beginTransaction();

            try {
                $stmtInsert = $pdo->prepare("
                    INSERT INTO participants_conversation (id_conversation, id_utilisateur, role, statut)
                    VALUES (?, ?, 'membre', 'actif')
                ");

                $noms = [];
                foreach ($nouveauxMembres as $idMembre) {
                    $stmtInsert->execute([$idConv, $idMembre]);
                    $noms[] = nomUtilisateur($pdo, (int) $idMembre);
                }

                // Message système
                $nomActeur = nomUtilisateur($pdo, (int) $idUtilisateur);
                $contenuSysteme = $nomActeur . ' a ajouté ' . implode(', ', $noms) . ' au groupe.';

                $pdo->prepare("
                    INSERT INTO messages (id_conversation, id_expediteur, contenu, type_message, statut, est_lu)
                    VALUES (?, ?, ?, 'systeme', 'envoye', 0)
                ")->execute([$idConv, $idUtilisateur, chiffrerMessage($contenuSysteme)]);

                // Notifications
                foreach ($nouveauxMembres as $idMembre) {
                    createNotification(
                        $pdo,
                        $idMembre,
                        $idUtilisateur,
                        'Ajouté à un groupe',
                        $nomActeur . ' vous a ajouté à un groupe.',
                        'message',
                        'conversation',
                        $idConv,
                        'normale'
                    );
                }

                $pdo->commit();

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }

            jsonResponse(['success' => true, 'nb_ajoutes' => count($nouveauxMembres)]);
        }
                /*======================================================
        RÉCUPÉRER LES INFOS D'UN UTILISATEUR (pour la modale groupe)
        ======================================================*/
        elseif ($action === 'get_user_info') {

            $idCible = (int) ($_POST['id_utilisateur'] ?? 0);
            if ($idCible <= 0) throw new Exception("Utilisateur invalide.");

            $stmt = $pdo->prepare("SELECT id_utilisateur, nom, prenom FROM utilisateurs WHERE id_utilisateur = ? LIMIT 1");
            $stmt->execute([$idCible]);
            $u = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$u) throw new Exception("Utilisateur introuvable.");

            $stmtPhoto = $pdo->prepare("
                SELECT chemin_fichier FROM medias_profil
                WHERE id_utilisateur = ? AND type_media = 'photo_profil' AND est_actif = 1
                ORDER BY id_media DESC LIMIT 1
            ");
            $stmtPhoto->execute([$idCible]);
            $photo = $stmtPhoto->fetchColumn();

            jsonResponse([
                'success' => true,
                'utilisateur' => [
                    'id'    => (int) $u['id_utilisateur'],
                    'nom'   => trim($u['prenom'] . ' ' . $u['nom']),
                    'photo' => photoProfilUrl($photo ?: null),
                ],
            ]);
        }

        /*======================================================
        RETIRER UN MEMBRE D'UN GROUPE
        ======================================================*/
        elseif ($action === 'remove_group_member') {

            $idConv   = (int) ($_POST['id_conversation'] ?? 0);
            $idCible  = (int) ($_POST['id_utilisateur'] ?? 0);

            if (!estParticipant($pdo, $idConv, $idUtilisateur)) {
                throw new Exception("Accès refusé.");
            }

            if ($idCible === (int) $idUtilisateur) {
                throw new Exception("Utilisez 'Quitter le groupe' pour vous retirer.");
            }

            // Vérifier admin
            $stmt = $pdo->prepare("
                SELECT role FROM participants_conversation
                WHERE id_conversation = ? AND id_utilisateur = ? AND statut = 'actif'
            ");
            $stmt->execute([$idConv, $idUtilisateur]);
            if ($stmt->fetchColumn() !== 'admin') {
                throw new Exception("Seul un administrateur peut retirer un membre.");
            }

            $pdo->beginTransaction();

            try {
                $pdo->prepare("
                    UPDATE participants_conversation
                    SET statut = 'quitte', date_left = NOW()
                    WHERE id_conversation = ? AND id_utilisateur = ?
                ")->execute([$idConv, $idCible]);

                $nomCible  = nomUtilisateur($pdo, $idCible);
                $nomActeur = nomUtilisateur($pdo, (int) $idUtilisateur);

                $contenuSysteme = $nomActeur . ' a retiré ' . $nomCible . ' du groupe.';

                $pdo->prepare("
                    INSERT INTO messages (id_conversation, id_expediteur, contenu, type_message, statut, est_lu)
                    VALUES (?, ?, ?, 'systeme', 'envoye', 0)
                ")->execute([$idConv, $idUtilisateur, chiffrerMessage($contenuSysteme)]);

                createNotification(
                    $pdo,
                    $idCible,
                    $idUtilisateur,
                    'Retiré d\'un groupe',
                    $nomActeur . ' vous a retiré d\'un groupe.',
                    'message',
                    'conversation',
                    $idConv,
                    'normale'
                );

                $pdo->commit();

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }

            jsonResponse(['success' => true]);
        }

        /*======================================================
        PROMOUVOIR / RÉTROGRADER UN MEMBRE
        ======================================================*/
        elseif ($action === 'toggle_group_admin') {

            $idConv  = (int) ($_POST['id_conversation'] ?? 0);
            $idCible = (int) ($_POST['id_utilisateur'] ?? 0);

            if (!estParticipant($pdo, $idConv, $idUtilisateur)) {
                throw new Exception("Accès refusé.");
            }

            // Vérifier admin
            $stmt = $pdo->prepare("
                SELECT role FROM participants_conversation
                WHERE id_conversation = ? AND id_utilisateur = ? AND statut = 'actif'
            ");
            $stmt->execute([$idConv, $idUtilisateur]);
            if ($stmt->fetchColumn() !== 'admin') {
                throw new Exception("Seul un administrateur peut modifier les rôles.");
            }

            if ($idCible === (int) $idUtilisateur) {
                throw new Exception("Vous ne pouvez pas modifier votre propre rôle.");
            }

            // Récupérer le rôle actuel
            $stmt = $pdo->prepare("
                SELECT role FROM participants_conversation
                WHERE id_conversation = ? AND id_utilisateur = ? AND statut = 'actif'
            ");
            $stmt->execute([$idConv, $idCible]);
            $roleActuel = $stmt->fetchColumn();

            if ($roleActuel === false) {
                throw new Exception("Membre introuvable.");
            }

            $nouveauRole = $roleActuel === 'admin' ? 'membre' : 'admin';

            $pdo->prepare("
                UPDATE participants_conversation
                SET role = ?
                WHERE id_conversation = ? AND id_utilisateur = ?
            ")->execute([$nouveauRole, $idConv, $idCible]);

            // Message système
            $nomCible  = nomUtilisateur($pdo, $idCible);
            $nomActeur = nomUtilisateur($pdo, (int) $idUtilisateur);

            $contenuSysteme = $nouveauRole === 'admin'
                ? $nomActeur . ' a promu ' . $nomCible . ' administrateur.'
                : $nomActeur . ' a rétrogradé ' . $nomCible . ' en membre.';

            $pdo->prepare("
                INSERT INTO messages (id_conversation, id_expediteur, contenu, type_message, statut, est_lu)
                VALUES (?, ?, ?, 'systeme', 'envoye', 0)
            ")->execute([$idConv, $idUtilisateur, chiffrerMessage($contenuSysteme)]);

            jsonResponse(['success' => true, 'nouveau_role' => $nouveauRole]);
        }

        /*======================================================
        QUITTER UN GROUPE
        ======================================================*/
        /*======================================================
        TRANSFÉRER LE RÔLE D'ADMIN
        ======================================================*/
        elseif ($action === 'transfer_ownership') {

            $idConv  = (int) ($_POST['id_conversation'] ?? 0);
            $idCible = (int) ($_POST['id_utilisateur'] ?? 0);

            if (!estParticipant($pdo, $idConv, $idUtilisateur)) {
                throw new Exception("Accès refusé.");
            }

            if ($idCible === (int) $idUtilisateur) {
                throw new Exception("Vous ne pouvez pas vous transférer le rôle à vous-même.");
            }

            $stmt = $pdo->prepare("
                SELECT c.type_conversation, pc.role AS mon_role
                FROM conversations c
                INNER JOIN participants_conversation pc
                    ON pc.id_conversation = c.id_conversation
                WHERE c.id_conversation = ?
                  AND pc.id_utilisateur = ?
                  AND pc.statut = 'actif'
            ");
            $stmt->execute([$idConv, $idUtilisateur]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row || $row['type_conversation'] !== 'groupe') {
                throw new Exception("Cette action est réservée aux groupes.");
            }

            if ($row['mon_role'] !== 'admin') {
                throw new Exception("Seul un administrateur peut transférer son rôle.");
            }

            $stmt = $pdo->prepare("
                SELECT 1 FROM participants_conversation
                WHERE id_conversation = ? AND id_utilisateur = ? AND statut = 'actif'
            ");
            $stmt->execute([$idConv, $idCible]);
            if (!$stmt->fetchColumn()) {
                throw new Exception("Membre introuvable ou inactif.");
            }

            $pdo->beginTransaction();

            try {
                $pdo->prepare("
                    UPDATE participants_conversation
                    SET role = 'admin'
                    WHERE id_conversation = ? AND id_utilisateur = ?
                ")->execute([$idConv, $idCible]);

                $pdo->prepare("
                    UPDATE participants_conversation
                    SET role = 'membre'
                    WHERE id_conversation = ? AND id_utilisateur = ?
                ")->execute([$idConv, $idUtilisateur]);

                $nomCible  = nomUtilisateur($pdo, $idCible);
                $nomActeur = nomUtilisateur($pdo, (int) $idUtilisateur);
                $contenuSysteme = $nomActeur . ' a transféré le rôle d\'administrateur à ' . $nomCible . '.';

                $pdo->prepare("
                    INSERT INTO messages (id_conversation, id_expediteur, contenu, type_message, statut, est_lu)
                    VALUES (?, ?, ?, 'systeme', 'envoye', 0)
                ")->execute([$idConv, $idUtilisateur, chiffrerMessage($contenuSysteme)]);

                createNotification(
                    $pdo,
                    $idCible,
                    $idUtilisateur,
                    'Vous êtes administrateur',
                    $nomActeur . ' vous a transféré le rôle d\'administrateur du groupe.',
                    'message',
                    'conversation',
                    $idConv,
                    'haute'
                );

                $pdo->commit();

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }

            jsonResponse(['success' => true]);
        }

        /*======================================================
        QUITTER UN GROUPE (transfert obligatoire si admin)
        ======================================================*/
        elseif ($action === 'leave_group') {

            $idConv = (int) ($_POST['id_conversation'] ?? 0);

            if (!estParticipant($pdo, $idConv, $idUtilisateur)) {
                throw new Exception("Accès refusé.");
            }

            $stmt = $pdo->prepare("SELECT type_conversation, id_createur FROM conversations WHERE id_conversation = ?");
            $stmt->execute([$idConv]);
            $conv = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$conv || $conv['type_conversation'] !== 'groupe') {
                throw new Exception("Ce n'est pas un groupe.");
            }

            $stmt = $pdo->prepare("
                SELECT role FROM participants_conversation
                WHERE id_conversation = ? AND id_utilisateur = ? AND statut = 'actif'
            ");
            $stmt->execute([$idConv, $idUtilisateur]);
            $monRole = $stmt->fetchColumn();

            $autres = getAutresParticipants($pdo, $idConv, (int) $idUtilisateur);

            if ($monRole === 'admin' && count($autres) > 0) {
                throw new Exception(
                    "Vous êtes administrateur. Veuillez d'abord transférer votre rôle à un autre membre avant de quitter le groupe."
                );
            }

            $dernierMembre = (count($autres) === 0);

            $pdo->beginTransaction();

            try {
                if ($dernierMembre) {
                    $pdo->prepare("DELETE FROM conversations WHERE id_conversation = ?")
                        ->execute([$idConv]);

                    $pdo->commit();
                    jsonResponse(['success' => true, 'groupe_supprime' => true]);
                }

                $pdo->prepare("
                    UPDATE participants_conversation
                    SET statut = 'quitte', date_left = NOW()
                    WHERE id_conversation = ? AND id_utilisateur = ?
                ")->execute([$idConv, $idUtilisateur]);

                $nomActeur = nomUtilisateur($pdo, (int) $idUtilisateur);
                $contenuSysteme = $nomActeur . ' a quitté le groupe.';

                $pdo->prepare("
                    INSERT INTO messages (id_conversation, id_expediteur, contenu, type_message, statut, est_lu)
                    VALUES (?, ?, ?, 'systeme', 'envoye', 0)
                ")->execute([$idConv, $idUtilisateur, chiffrerMessage($contenuSysteme)]);

                foreach ($autres as $idDestinataire) {
                    createNotification(
                        $pdo,
                        $idDestinataire,
                        $idUtilisateur,
                        'Un membre a quitté le groupe',
                        $nomActeur . ' a quitté le groupe.',
                        'message',
                        'conversation',
                        $idConv,
                        'basse'
                    );
                }

                $pdo->commit();

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }

            jsonResponse(['success' => true]);
        }

        /*======================================================
        SUPPRIMER UN GROUPE
        ======================================================*/
        elseif ($action === 'delete_group') {

            $idConv = (int) ($_POST['id_conversation'] ?? 0);

            if (!estParticipant($pdo, $idConv, $idUtilisateur)) {
                throw new Exception("Accès refusé.");
            }

            // Vérifier que c'est bien un groupe et que l'utilisateur est admin
            $stmt = $pdo->prepare("
                SELECT c.type_conversation, pc.role
                FROM conversations c
                INNER JOIN participants_conversation pc
                    ON pc.id_conversation = c.id_conversation
                WHERE c.id_conversation = ?
                  AND pc.id_utilisateur = ?
                  AND pc.statut = 'actif'
            ");
            $stmt->execute([$idConv, $idUtilisateur]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row || $row['type_conversation'] !== 'groupe') {
                throw new Exception("Ce n'est pas un groupe.");
            }

            if ($row['role'] !== 'admin') {
                throw new Exception("Seul un administrateur peut supprimer le groupe.");
            }

            // Notifier tous les membres actifs avant suppression
            $autres = getAutresParticipants($pdo, $idConv, (int) $idUtilisateur);
            $nomActeur = nomUtilisateur($pdo, (int) $idUtilisateur);

            foreach ($autres as $idDestinataire) {
                createNotification(
                    $pdo,
                    $idDestinataire,
                    $idUtilisateur,
                    'Groupe supprimé',
                    $nomActeur . ' a supprimé le groupe.',
                    'message',
                    'conversation',
                    $idConv,
                    'basse'
                );
            }

            // Suppression (cascade sur participants + messages via FK)
            $pdo->prepare("DELETE FROM conversations WHERE id_conversation = ?")
                ->execute([$idConv]);

            jsonResponse(['success' => true]);
        }
                /*======================================================
        GÉNÉRER / RÉCUPÉRER LE LIEN D'INVITATION
        ======================================================*/
        elseif ($action === 'generate_invite_link') {

            $idConv    = (int) ($_POST['id_conversation'] ?? 0);
            $regenerer = !empty($_POST['regenerer']);

            if (!estParticipant($pdo, $idConv, $idUtilisateur)) {
                throw new Exception("Accès refusé.");
            }

            $stmt = $pdo->prepare("
                SELECT c.type_conversation, pc.role, c.invite_token, c.invite_active
                FROM conversations c
                INNER JOIN participants_conversation pc
                    ON pc.id_conversation = c.id_conversation
                WHERE c.id_conversation = ?
                  AND pc.id_utilisateur = ?
                  AND pc.statut = 'actif'
            ");
            $stmt->execute([$idConv, $idUtilisateur]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row || $row['type_conversation'] !== 'groupe') {
                throw new Exception("Cette action est réservée aux groupes.");
            }

            if ($row['role'] !== 'admin') {
                throw new Exception("Seul un administrateur peut gérer le lien d'invitation.");
            }

            $token = $row['invite_token'];
            $actif = (int) $row['invite_active'];

            if (empty($token) || $regenerer) {
                $token = bin2hex(random_bytes(24));
                $pdo->prepare("
                    UPDATE conversations
                    SET invite_token = ?, invite_active = 1
                    WHERE id_conversation = ?
                ")->execute([$token, $idConv]);
                $actif = 1;
            }

            jsonResponse([
                'success' => true,
                'token'   => $token,
                'actif'   => $actif,
                'lien'    => rtrim(BASE_URL, '/') . '/join_group.php?token=' . $token,
            ]);
        }

        /*======================================================
        ACTIVER / DÉSACTIVER LE LIEN D'INVITATION
        ======================================================*/
        elseif ($action === 'toggle_invite') {

            $idConv = (int) ($_POST['id_conversation'] ?? 0);

            if (!estParticipant($pdo, $idConv, $idUtilisateur)) {
                throw new Exception("Accès refusé.");
            }

            $stmt = $pdo->prepare("
                SELECT c.type_conversation, pc.role, c.invite_active
                FROM conversations c
                INNER JOIN participants_conversation pc
                    ON pc.id_conversation = c.id_conversation
                WHERE c.id_conversation = ?
                  AND pc.id_utilisateur = ?
                  AND pc.statut = 'actif'
            ");
            $stmt->execute([$idConv, $idUtilisateur]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row || $row['type_conversation'] !== 'groupe') {
                throw new Exception("Cette action est réservée aux groupes.");
            }

            if ($row['role'] !== 'admin') {
                throw new Exception("Seul un administrateur peut gérer le lien d'invitation.");
            }

            $nouvelEtat = ((int) $row['invite_active'] === 1) ? 0 : 1;

            $pdo->prepare("
                UPDATE conversations
                SET invite_active = ?
                WHERE id_conversation = ?
            ")->execute([$nouvelEtat, $idConv]);

            jsonResponse([
                'success' => true,
                'actif'   => $nouvelEtat,
            ]);
        }

        /*======================================================
        REJOINDRE UN GROUPE VIA LIEN D'INVITATION
        ======================================================*/
        elseif ($action === 'join_by_invite') {

            $token = trim($_POST['token'] ?? '');

            if (empty($token)) {
                throw new Exception("Lien d'invitation invalide.");
            }

            $stmt = $pdo->prepare("
                SELECT id_conversation, nom_groupe, invite_active, statut
                FROM conversations
                WHERE invite_token = ? AND type_conversation = 'groupe'
                LIMIT 1
            ");
            $stmt->execute([$token]);
            $conv = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$conv) {
                throw new Exception("Ce lien d'invitation est invalide ou a été révoqué.");
            }

            if ((int) $conv['invite_active'] !== 1) {
                throw new Exception("Ce lien d'invitation a été désactivé.");
            }

            if ($conv['statut'] !== 'active') {
                throw new Exception("Ce groupe n'est plus disponible.");
            }

            $idConv = (int) $conv['id_conversation'];

            $stmt = $pdo->prepare("
                SELECT statut FROM participants_conversation
                WHERE id_conversation = ? AND id_utilisateur = ?
            ");
            $stmt->execute([$idConv, $idUtilisateur]);
            $statutActuel = $stmt->fetchColumn();

            if ($statutActuel === 'actif') {
                jsonResponse([
                    'success' => true,
                    'id_conversation' => $idConv,
                    'deja_membre' => true,
                ]);
            }

            if ($statutActuel === 'banni') {
                throw new Exception("Vous avez été banni de ce groupe.");
            }

            $pdo->beginTransaction();

            try {
                if ($statutActuel === 'quitte') {
                    $pdo->prepare("
                        UPDATE participants_conversation
                        SET statut = 'actif', date_left = NULL
                        WHERE id_conversation = ? AND id_utilisateur = ?
                    ")->execute([$idConv, $idUtilisateur]);
                } else {
                    $pdo->prepare("
                        INSERT INTO participants_conversation (id_conversation, id_utilisateur, role, statut)
                        VALUES (?, ?, 'membre', 'actif')
                    ")->execute([$idConv, $idUtilisateur]);
                }

                $nomActeur = nomUtilisateur($pdo, (int) $idUtilisateur);
                $contenuSysteme = $nomActeur . ' a rejoint le groupe.';

                $pdo->prepare("
                    INSERT INTO messages (id_conversation, id_expediteur, contenu, type_message, statut, est_lu)
                    VALUES (?, ?, ?, 'systeme', 'envoye', 0)
                ")->execute([$idConv, $idUtilisateur, chiffrerMessage($contenuSysteme)]);

                $pdo->commit();

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }

            jsonResponse([
                'success' => true,
                'id_conversation' => $idConv,
            ]);
        }

        /*======================================================
        SUPPRESSION D'UN MESSAGE (soft delete)
        ======================================================*/
        elseif ($action === 'delete_message') {

            $idMessage = (int) ($_POST['id_message'] ?? 0);

            $pdo->prepare("
                UPDATE messages
                SET statut = 'supprime', contenu = NULL
                WHERE id_message = ? AND id_expediteur = ?
            ")->execute([$idMessage, $idUtilisateur]);

            jsonResponse(['success' => true]);
        }

        /*======================================================
        MODIFICATION D'UN MESSAGE TEXTE
        ======================================================*/
        elseif ($action === 'edit_message') {

            $idMessage = (int) ($_POST['id_message'] ?? 0);
            $contenu   = trim($_POST['contenu'] ?? '');

            if ($contenu === '') {
                throw new Exception("Le message ne peut pas être vide.");
            }

            $pdo->prepare("
                UPDATE messages
                SET contenu = ?
                WHERE id_message = ? AND id_expediteur = ? AND type_message = 'texte' AND statut != 'supprime'
            ")->execute([chiffrerMessage($contenu), $idMessage, $idUtilisateur]);

            jsonResponse(['success' => true]);
        }
                /*======================================================
        ÉPINGLER UN MESSAGE
        ======================================================*/
        elseif ($action === 'pin_message') {

            $idConv     = (int) ($_POST['id_conversation'] ?? 0);
            $idMessage  = (int) ($_POST['id_message'] ?? 0);

            if (!estParticipant($pdo, $idConv, $idUtilisateur)) {
                throw new Exception("Accès refusé.");
            }

            /* Vérifier que c'est bien un groupe et que l'utilisateur est admin */
            $stmt = $pdo->prepare("
                SELECT c.type_conversation, pc.role
                FROM conversations c
                INNER JOIN participants_conversation pc
                    ON pc.id_conversation = c.id_conversation
                WHERE c.id_conversation = ?
                  AND pc.id_utilisateur = ?
                  AND pc.statut = 'actif'
            ");
            $stmt->execute([$idConv, $idUtilisateur]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row || $row['type_conversation'] !== 'groupe') {
                throw new Exception("Cette action est réservée aux groupes.");
            }

            if ($row['role'] !== 'admin') {
                throw new Exception("Seul un administrateur peut épingler un message.");
            }

            /* Vérifier que le message existe bien dans cette conversation */
            $stmt = $pdo->prepare("
                SELECT id_message FROM messages
                WHERE id_message = ? AND id_conversation = ? AND statut != 'supprime'
            ");
            $stmt->execute([$idMessage, $idConv]);
            if (!$stmt->fetchColumn()) {
                throw new Exception("Message introuvable.");
            }

            $pdo->beginTransaction();

            try {
                /* Désépingler tous les autres messages de cette conversation */
                $pdo->prepare("
                    UPDATE messages
                    SET epingle = 0, epingle_par = NULL, epingle_at = NULL
                    WHERE id_conversation = ? AND epingle = 1
                ")->execute([$idConv]);

                /* Épingler le message choisi */
                $pdo->prepare("
                    UPDATE messages
                    SET epingle = 1, epingle_par = ?, epingle_at = NOW()
                    WHERE id_message = ? AND id_conversation = ?
                ")->execute([$idUtilisateur, $idMessage, $idConv]);

                /* Message système */
                $nomActeur = nomUtilisateur($pdo, (int) $idUtilisateur);
                $contenuSysteme = $nomActeur . ' a épinglé un message.';

                $pdo->prepare("
                    INSERT INTO messages (id_conversation, id_expediteur, contenu, type_message, statut, est_lu)
                    VALUES (?, ?, ?, 'systeme', 'envoye', 0)
                ")->execute([$idConv, $idUtilisateur, chiffrerMessage($contenuSysteme)]);

                $pdo->commit();

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }

            jsonResponse(['success' => true]);
        }

        /*======================================================
        DÉSÉPINGLER UN MESSAGE
        ======================================================*/
        elseif ($action === 'unpin_message') {

            $idConv = (int) ($_POST['id_conversation'] ?? 0);

            if (!estParticipant($pdo, $idConv, $idUtilisateur)) {
                throw new Exception("Accès refusé.");
            }

            /* Vérifier admin */
            $stmt = $pdo->prepare("
                SELECT c.type_conversation, pc.role
                FROM conversations c
                INNER JOIN participants_conversation pc
                    ON pc.id_conversation = c.id_conversation
                WHERE c.id_conversation = ?
                  AND pc.id_utilisateur = ?
                  AND pc.statut = 'actif'
            ");
            $stmt->execute([$idConv, $idUtilisateur]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row || $row['type_conversation'] !== 'groupe') {
                throw new Exception("Cette action est réservée aux groupes.");
            }

            if ($row['role'] !== 'admin') {
                throw new Exception("Seul un administrateur peut désépingler.");
            }

            $pdo->prepare("
                UPDATE messages
                SET epingle = 0, epingle_par = NULL, epingle_at = NULL
                WHERE id_conversation = ? AND epingle = 1
            ")->execute([$idConv]);

            /* Message système */
            $nomActeur = nomUtilisateur($pdo, (int) $idUtilisateur);
            $contenuSysteme = $nomActeur . ' a désépinglé le message.';

            $pdo->prepare("
                INSERT INTO messages (id_conversation, id_expediteur, contenu, type_message, statut, est_lu)
                VALUES (?, ?, ?, 'systeme', 'envoye', 0)
            ")->execute([$idConv, $idUtilisateur, chiffrerMessage($contenuSysteme)]);

            jsonResponse(['success' => true]);
        }

        /*======================================================
        BANNIR UN MEMBRE (définitif)
        ======================================================*/
        elseif ($action === 'ban_group_member') {

            $idConv  = (int) ($_POST['id_conversation'] ?? 0);
            $idCible = (int) ($_POST['id_utilisateur'] ?? 0);

            if (!estParticipant($pdo, $idConv, $idUtilisateur)) {
                throw new Exception("Accès refusé.");
            }

            if ($idCible === (int) $idUtilisateur) {
                throw new Exception("Vous ne pouvez pas vous bannir vous-même.");
            }

            /* Vérifier admin */
            $stmt = $pdo->prepare("
                SELECT c.type_conversation, pc.role
                FROM conversations c
                INNER JOIN participants_conversation pc
                    ON pc.id_conversation = c.id_conversation
                WHERE c.id_conversation = ?
                  AND pc.id_utilisateur = ?
                  AND pc.statut = 'actif'
            ");
            $stmt->execute([$idConv, $idUtilisateur]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row || $row['type_conversation'] !== 'groupe') {
                throw new Exception("Cette action est réservée aux groupes.");
            }

            if ($row['role'] !== 'admin') {
                throw new Exception("Seul un administrateur peut bannir un membre.");
            }

            /* Vérifier que la cible est bien membre actif */
            $stmt = $pdo->prepare("
                SELECT role FROM participants_conversation
                WHERE id_conversation = ? AND id_utilisateur = ? AND statut = 'actif'
            ");
            $stmt->execute([$idConv, $idCible]);
            $roleCible = $stmt->fetchColumn();

            if ($roleCible === false) {
                throw new Exception("Membre introuvable ou déjà retiré.");
            }

            $pdo->beginTransaction();

            try {
                $pdo->prepare("
                    UPDATE participants_conversation
                    SET statut = 'banni', date_left = NOW()
                    WHERE id_conversation = ? AND id_utilisateur = ?
                ")->execute([$idConv, $idCible]);

                $nomCible  = nomUtilisateur($pdo, $idCible);
                $nomActeur = nomUtilisateur($pdo, (int) $idUtilisateur);

                $contenuSysteme = $nomActeur . ' a banni ' . $nomCible . ' du groupe.';
                $pdo->prepare("
                    INSERT INTO messages (id_conversation, id_expediteur, contenu, type_message, statut, est_lu)
                    VALUES (?, ?, ?, 'systeme', 'envoye', 0)
                ")->execute([$idConv, $idUtilisateur, chiffrerMessage($contenuSysteme)]);

                createNotification(
                    $pdo,
                    $idCible,
                    $idUtilisateur,
                    'Banni d\'un groupe',
                    $nomActeur . ' vous a banni du groupe.',
                    'message',
                    'conversation',
                    $idConv,
                    'haute'
                );

                $pdo->commit();

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }

            jsonResponse(['success' => true]);
        }

        else {
            throw new Exception("Action inconnue.");
        }

    } catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        jsonResponse(['success' => false, 'message' => $e->getMessage()]);
    }
}

/*==========================================================
RENDU HTML (GET) — coquille vide, tout est construit en JS
==========================================================*/
?>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/recruteur/messages.css">

<div id="messagesFullView"
     class="messages-fullview"
     data-view-url="<?= BASE_URL ?>pages/recruteur/views/messages.php"
     data-me="<?= (int) $idUtilisateur ?>">
</div>