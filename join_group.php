<?php
/* ============================================================
   JOIN_GROUP.PHP — Rejoindre un groupe via lien d'invitation
   Emplacement : reseau_social/join_group.php
   ============================================================ */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/check_auth.php';
require_once __DIR__ . '/config/crypto.php';

$user = checkAuth(['candidat', 'recruteur']);
$pdo  = Database::connect();

$idUtilisateur   = (int) ($user['id_utilisateur'] ?? $user['id'] ?? 0);
$typeUtilisateur = $user['type_utilisateur'] ?? 'candidat';

if ($idUtilisateur <= 0) {
    die("Utilisateur introuvable.");
}

$token = trim($_GET['token'] ?? '');

if (empty($token) || !preg_match('/^[a-f0-9]{48}$/i', $token)) {
    die("Lien d'invitation invalide.");
}

$stmt = $pdo->prepare("
    SELECT id_conversation, nom_groupe, invite_active, statut
    FROM conversations
    WHERE invite_token = ?
      AND type_conversation = 'groupe'
    LIMIT 1
");
$stmt->execute([$token]);
$conv = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$conv) {
    die("Ce lien d'invitation est invalide ou a été révoqué.");
}

if ((int) $conv['invite_active'] !== 1) {
    die("Ce lien d'invitation a été désactivé par l'administrateur.");
}

if (!empty($conv['statut']) && $conv['statut'] !== 'active') {
    die("Ce groupe n'est plus disponible.");
}
$idConv = (int) $conv['id_conversation'];

$stmt = $pdo->prepare("
    SELECT statut FROM participants_conversation
    WHERE id_conversation = ? AND id_utilisateur = ?
");
$stmt->execute([$idConv, $idUtilisateur]);
$statutActuel = $stmt->fetchColumn();

if ($statutActuel === 'banni') {
    die("Vous avez été banni de ce groupe.");
}

$dashboardPath = ($typeUtilisateur === 'recruteur')
    ? 'pages/recruteur/recruteurdashboard.php'
    : 'pages/candidat/candidatdashboard.php';

$redirectUrl = rtrim(BASE_URL, '/') . '/' . $dashboardPath . '#messages?open=' . $idConv;

if ($statutActuel === 'actif') {
    header("Location: " . $redirectUrl);
    exit;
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
            INSERT INTO participants_conversation
                (id_conversation, id_utilisateur, role, statut)
            VALUES (?, ?, 'membre', 'actif')
        ")->execute([$idConv, $idUtilisateur]);
    }

    $stmtNom = $pdo->prepare("
        SELECT prenom, nom FROM utilisateurs WHERE id_utilisateur = ? LIMIT 1
    ");
    $stmtNom->execute([$idUtilisateur]);
    $u = $stmtNom->fetch(PDO::FETCH_ASSOC);
    $nomActeur = trim(($u['prenom'] ?? '') . ' ' . ($u['nom'] ?? ''));
    if ($nomActeur === '') $nomActeur = 'Un utilisateur';

    $contenuSysteme = $nomActeur . ' a rejoint le groupe via un lien d\'invitation.';

    $pdo->prepare("
        INSERT INTO messages
            (id_conversation, id_expediteur, contenu, type_message, statut, est_lu)
        VALUES (?, ?, ?, 'systeme', 'envoye', 0)
    ")->execute([$idConv, $idUtilisateur, chiffrerMessage($contenuSysteme)]);

    $stmtAutres = $pdo->prepare("
        SELECT id_utilisateur FROM participants_conversation
        WHERE id_conversation = ? AND id_utilisateur != ? AND statut = 'actif'
    ");
    $stmtAutres->execute([$idConv, $idUtilisateur]);
    $autres = $stmtAutres->fetchAll(PDO::FETCH_COLUMN);

    if (!empty($autres)) {
        $stmtNotif = $pdo->prepare("
            INSERT INTO notifications
                (id_utilisateur, id_emetteur, titre, message,
                 type_notification, reference_id, reference_type,
                 priorite, lu, canal, created_at)
            VALUES (?, ?, ?, ?, 'message', ?, 'conversation', 'normale', 0, 'app', NOW())
        ");

        $titre   = 'Nouveau membre dans "' . ($conv['nom_groupe'] ?: 'votre groupe') . '"';
        $message = $nomActeur . ' a rejoint le groupe.';

        foreach ($autres as $idDest) {
            $stmtNotif->execute([
                (int) $idDest,
                $idUtilisateur,
                $titre,
                $message,
                $idConv,
            ]);
        }
    }

    $pdo->commit();

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    die("Erreur lors de l'ajout au groupe : " . htmlspecialchars($e->getMessage()));
}

header("Location: " . $redirectUrl);
exit;