<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once "../config/database.php";
require_once "../config/helpers.php";

// 🔑 récupérer token depuis JSON
$data = json_decode(file_get_contents("php://input"), true) ?? [];

$token = $data['access_token'] ?? null;

if (!$token) {
    sendResponse(false, "Token manquant");
}

try {
    $pdo = Database::connect();

    // 🔥 désactiver session
    $stmt = $pdo->prepare("
        UPDATE sessions
        SET statut = 'revoquee'
        WHERE token = ? AND statut = 'active'
    ");
    $stmt->execute([$token]);

    sendResponse(true, "Déconnexion réussie");

} catch (PDOException $e) {
    error_log("LOGOUT ERROR: " . $e->getMessage());
    sendResponse(false, "Erreur serveur");
}