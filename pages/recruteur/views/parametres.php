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

function jsonResponse(array $data): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    try {

        /*======================================================
        MODIFICATION DU MOT DE PASSE
        ======================================================*/
        if ($action === 'change_password') {

            $ancien = $_POST['ancien_mot_de_passe'] ?? '';
            $nouveau = $_POST['nouveau_mot_de_passe'] ?? '';
            $confirmation = $_POST['confirmation'] ?? '';

            if ($ancien === '' || $nouveau === '' || $confirmation === '') {
                throw new Exception("Tous les champs sont obligatoires.");
            }

            if (strlen($nouveau) < 8) {
                throw new Exception("Le nouveau mot de passe doit contenir au moins 8 caractères.");
            }

            if ($nouveau !== $confirmation) {
                throw new Exception("La confirmation ne correspond pas au nouveau mot de passe.");
            }

            $stmt = $pdo->prepare("SELECT mot_de_passe FROM utilisateurs WHERE id_utilisateur = ?");
            $stmt->execute([$idUtilisateur]);
            $hashActuel = $stmt->fetchColumn();

            if (!$hashActuel || !password_verify($ancien, $hashActuel)) {
                throw new Exception("Le mot de passe actuel est incorrect.");
            }

            $nouveauHash = password_hash($nouveau, PASSWORD_DEFAULT);

            $pdo->prepare("UPDATE utilisateurs SET mot_de_passe = ? WHERE id_utilisateur = ?")
                ->execute([$nouveauHash, $idUtilisateur]);

            jsonResponse(['success' => true, 'message' => 'Mot de passe modifié avec succès.']);
        }

        else {
            throw new Exception("Action inconnue.");
        }

    } catch (Throwable $e) {
        jsonResponse(['success' => false, 'message' => $e->getMessage()]);
    }
}

$baseUrl = defined('BASE_URL') ? BASE_URL : '/reseau/';
?>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/recruteur/parametres.css">

<div class="pr-page" id="recruteurParametresPage"
     data-view-url="<?= BASE_URL ?>pages/recruteur/views/parametres.php"
     data-logout-url="<?= $baseUrl ?>api/auth/logout.php">

    <div class="pr-header">
        <h1>Paramètres</h1>
        <p>Gérez la sécurité, votre compte et vos préférences.</p>
    </div>

    <section class="pr-block">
        <div class="pr-block-icon"><i class="fa-solid fa-user"></i></div>
        <div class="pr-block-content">
            <h3>Compte</h3>
            <p>Votre identité et vos informations personnelles.</p>
        </div>
        <button type="button" class="secondary-action" id="prGoProfilBtn">Gérer mon profil</button>
    </section>

    <section class="pr-block">
        <div class="pr-block-icon"><i class="fa-solid fa-lock"></i></div>
        <div class="pr-block-content">
            <h3>Sécurité</h3>
            <p>Protégez votre compte en modifiant votre mot de passe.</p>
        </div>
        <button type="button" class="secondary-action" id="prTogglePasswordFormBtn">Modifier le mot de passe</button>
    </section>

    <div class="pr-password-form" id="prPasswordForm" style="display:none;">
        <form id="prPasswordFormEl">
            <div class="pr-form-group">
                <label>Mot de passe actuel</label>
                <input type="password" name="ancien_mot_de_passe" required>
            </div>
            <div class="pr-form-group">
                <label>Nouveau mot de passe</label>
                <input type="password" name="nouveau_mot_de_passe" required minlength="8">
            </div>
            <div class="pr-form-group">
                <label>Confirmer le nouveau mot de passe</label>
                <input type="password" name="confirmation" required minlength="8">
            </div>
            <div class="pr-form-actions">
                <button type="button" class="secondary-action" id="prCancelPasswordBtn">Annuler</button>
                <button type="submit" class="primary-action" id="prSubmitPasswordBtn">Enregistrer</button>
            </div>
        </form>
    </div>

    <section class="pr-block">
        <div class="pr-block-icon"><i class="fa-solid fa-right-from-bracket"></i></div>
        <div class="pr-block-content">
            <h3>Session</h3>
            <p>Vous êtes actuellement connecté.</p>
        </div>
        <button type="button" class="pr-btn-danger" id="prLogoutBtn">Se déconnecter</button>
    </section>

    <div class="pr-toast-container" id="prToastContainer"></div>

</div>

<script src="<?= BASE_URL ?>assets/js/recruteur/parametres.js"></script>