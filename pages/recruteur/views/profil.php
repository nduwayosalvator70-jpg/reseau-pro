<?php
require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['recruteur']);
$pdo  = Database::connect();

$idUtilisateur = $user['id_utilisateur'] ?? $user['id'] ?? 0;

if (!$idUtilisateur) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Utilisateur introuvable.']);
    exit;
}

/*==========================================================
DOSSIER UPLOAD AVATAR (réutilise le même dossier que le candidat)
==========================================================*/
$uploadDirFs  = __DIR__ . "/../../../uploads/profils/";
$uploadDirWeb = "uploads/profils/";
if (!is_dir($uploadDirFs)) mkdir($uploadDirFs, 0755, true);

$extensionsAutorisees = ['jpg', 'jpeg', 'png', 'webp'];
$tailleMaxOctets = 5 * 1024 * 1024;

function jsonResponse(array $data): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function rpPhotoUrl(?string $chemin): string
{
    return !empty($chemin) ? BASE_URL . $chemin : BASE_URL . "assets/images/default-avatar.png";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    try {

        /*======================================================
        RÉCUPÉRATION DU PROFIL
        ======================================================*/
        if ($action === 'get_profile') {

            $stmt = $pdo->prepare("SELECT nom, prenom, email, telephone FROM utilisateurs WHERE id_utilisateur = ?");
            $stmt->execute([$idUtilisateur]);
            $u = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$u) throw new Exception("Utilisateur introuvable.");

            $stmt = $pdo->prepare("
                SELECT chemin_fichier FROM medias_profil
                WHERE id_utilisateur = ? AND type_media = 'photo_profil' AND est_actif = 1
                ORDER BY id_media DESC LIMIT 1
            ");
            $stmt->execute([$idUtilisateur]);
            $photo = rpPhotoUrl($stmt->fetchColumn() ?: null);

            $stmt = $pdo->prepare("SELECT nom, secteur, logo, statut_verification FROM entreprises WHERE id_utilisateur = ?");
            $stmt->execute([$idUtilisateur]);
            $e = $stmt->fetch(PDO::FETCH_ASSOC);

            jsonResponse([
                'success' => true,
                'profil' => [
                    'nom' => $u['nom'], 'prenom' => $u['prenom'],
                    'email' => $u['email'], 'telephone' => $u['telephone'],
                    'photo' => $photo,
                ],
                'entreprise' => $e ? [
                    'nom' => $e['nom'], 'secteur' => $e['secteur'],
                    'logo' => !empty($e['logo']) ? BASE_URL . "uploads/entreprises/" . $e['logo'] : BASE_URL . "assets/images/default-company.png",
                    'verifiee' => $e['statut_verification'] === 'verifie',
                ] : null,
            ]);
        }

        /*======================================================
        MISE À JOUR DES INFORMATIONS PERSONNELLES
        ======================================================*/
        elseif ($action === 'update_profile') {

            $nom = trim($_POST['nom'] ?? '');
            $prenom = trim($_POST['prenom'] ?? '');
            $telephone = trim($_POST['telephone'] ?? '');

            if ($nom === '' || $prenom === '') {
                throw new Exception("Le nom et le prénom sont obligatoires.");
            }

            $pdo->prepare("UPDATE utilisateurs SET nom = ?, prenom = ?, telephone = ? WHERE id_utilisateur = ?")
                ->execute([$nom, $prenom, $telephone ?: null, $idUtilisateur]);

            jsonResponse(['success' => true, 'message' => 'Profil mis à jour avec succès.']);
        }

        /*======================================================
        UPLOAD DE L'AVATAR
        ======================================================*/
        elseif ($action === 'upload_avatar') {

            if (empty($_FILES['avatar']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
                throw new Exception("Aucune image valide reçue.");
            }

            $file = $_FILES['avatar'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

            if (!in_array($ext, $extensionsAutorisees, true)) {
                throw new Exception("Format non autorisé (jpg, jpeg, png, webp uniquement).");
            }
            if ($file['size'] > $tailleMaxOctets) {
                throw new Exception("L'image dépasse la taille maximale de 5 Mo.");
            }

            $nomFichier = "avatar_rec_" . $idUtilisateur . "_" . uniqid() . "." . $ext;
            $cheminFs = $uploadDirFs . $nomFichier;
            $cheminWeb = $uploadDirWeb . $nomFichier;

            if (!move_uploaded_file($file['tmp_name'], $cheminFs)) {
                throw new Exception("Erreur lors de l'enregistrement du fichier.");
            }

            $pdo->beginTransaction();

            $pdo->prepare("
                UPDATE medias_profil SET est_actif = 0
                WHERE id_utilisateur = ? AND type_media = 'photo_profil'
            ")->execute([$idUtilisateur]);

            $pdo->prepare("
                INSERT INTO medias_profil (id_utilisateur, type_media, nom_fichier, chemin_fichier, taille_fichier, est_actif)
                VALUES (?, 'photo_profil', ?, ?, ?, 1)
            ")->execute([$idUtilisateur, $nomFichier, $cheminWeb, $file['size']]);

            $pdo->commit();

            jsonResponse(['success' => true, 'message' => 'Photo de profil mise à jour.', 'photo' => rpPhotoUrl($cheminWeb)]);
        }

        else {
            throw new Exception("Action inconnue.");
        }

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => $e->getMessage()]);
    }
}

?>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/recruteur/profil.css">

<div class="rp-page" id="recruteurProfilPage" data-view-url="<?= BASE_URL ?>pages/recruteur/views/profil.php">

    <div class="rp-header">
        <h1>Profil</h1>
        <p>Gérez vos informations personnelles.</p>
    </div>

    <div class="rp-card" id="rpCard">
        <div class="rp-skeleton-line"></div>
        <div class="rp-skeleton-line short"></div>
    </div>

    <div class="rp-toast-container" id="rpToastContainer"></div>

</div>

<script src="<?= BASE_URL ?>assets/js/recruteur/profil.js"></script>