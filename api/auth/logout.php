<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once "../../config/database.php";
require_once "../../config/session.php";
require_once "../../config/helpers.php";

try {

    if (!isset($_SESSION['user'])) {
        sendResponse(true, "Déjà déconnecté");
    }

    $user = $_SESSION['user'];

    $pdo = Database::connect();

    // 🔥 Révoquer la session active en base
    $stmt = $pdo->prepare("
        UPDATE sessions
        SET statut = 'revoquee'
        WHERE id_utilisateur = ? AND token = ?
    ");

    $stmt->execute([
        $user['id'],
        $user['access_token']
    ]);

    // 🧹 Détruire session PHP
    $_SESSION = [];

    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }

    session_destroy();

    sendResponse(true, "Déconnexion réussie");

} catch (PDOException $e) {
    error_log("LOGOUT ERROR: " . $e->getMessage());
    sendResponse(false, "Erreur serveur");
}