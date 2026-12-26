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
require_once "../../config/helpers.php";
require_once "../../config/session.php";

$data = json_decode(file_get_contents("php://input"), true) ?? [];

$email = trim($data['email'] ?? '');
$mot_de_passe = $data['mot_de_passe'] ?? '';

if (!$email || !$mot_de_passe) {
    sendResponse(false, "Champs obligatoires manquants");
}

try {

    $pdo = Database::connect();

    // 🔍 chercher utilisateur avec rôle + statut
    $stmt = $pdo->prepare("
        SELECT
            id_utilisateur,
            nom,
            prenom,
            email,
            mot_de_passe,
            statut_compte,
            type_utilisateur
        FROM utilisateurs
        WHERE email = ?
        LIMIT 1
    ");

    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    // ❌ utilisateur introuvable ou mauvais mot de passe
    if (!$user || !password_verify($mot_de_passe, $user['mot_de_passe'])) {
        sendResponse(false, "Email ou mot de passe incorrect");
    }

    // 🚨 statut compte
    if ($user['statut_compte'] !== 'actif') {
        sendResponse(false, "Compte bloqué ou en attente d'activation");
    }

    // 🔥 révoquer anciennes sessions
    $pdo->prepare("
        UPDATE sessions
        SET statut = 'revoquee'
        WHERE id_utilisateur = ? AND statut = 'active'
    ")->execute([$user['id_utilisateur']]);

    // 🔐 tokens
    $access_token  = bin2hex(random_bytes(32));
    $refresh_token = bin2hex(random_bytes(64));

    $expires_at = date('Y-m-d H:i:s', strtotime('+24 hours'));

    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? null;

    // 💾 session DB
    $stmt = $pdo->prepare("
        INSERT INTO sessions (
            id_utilisateur,
            token,
            refresh_token,
            ip_address,
            user_agent,
            statut,
            date_expiration,
            last_activity
        )
        VALUES (?, ?, ?, ?, ?, 'active', ?, NOW())
    ");

    $stmt->execute([
        $user['id_utilisateur'],
        $access_token,
        $refresh_token,
        $ip,
        $ua,
        $expires_at
    ]);

    // 🔐 SESSION PHP
    $_SESSION['user'] = [
        "id" => $user['id_utilisateur'],
        "nom" => $user['nom'],
        "prenom" => $user['prenom'],
        "email" => $user['email'],
        "role" => $user['type_utilisateur'],
        "statut" => $user['statut_compte'],
        "access_token" => $access_token,
        "refresh_token" => $refresh_token
    ];

    // 🚀 redirection selon rôle
    $redirect = '';

    if ($user['type_utilisateur'] === 'admin') {
        $redirect = "pages/admin/adminDashboard.php";
    }
    elseif ($user['type_utilisateur'] === 'recruteur') {
        $redirect = "pages/recruteur/recruteurDashboard.php";
    }
    else {
        $redirect = "pages/candidat/candidatDashboard.php";
    }

    // 📤 réponse finale
    sendResponse(true, "Connexion réussie", [
        "access_token" => $access_token,
        "refresh_token" => $refresh_token,
         "expires_in" => 86400,
        "redirect" => $redirect,
        "user" => [
            "id" => $user['id_utilisateur'],
            "nom" => $user['nom'],
            "prenom" => $user['prenom'],
            "email" => $user['email'],
            "role" => $user['type_utilisateur'],
            "statut" => $user['statut_compte']
        ]
    ]);

} catch (PDOException $e) {
    error_log("LOGIN ERROR: " . $e->getMessage());
    sendResponse(false, "Erreur serveur");
}