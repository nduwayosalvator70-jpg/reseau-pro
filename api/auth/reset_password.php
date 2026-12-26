<?php
header("Content-Type: application/json");

require_once "../../config/database.php";

$pdo = Database::connect();

$data = json_decode(file_get_contents("php://input"), true);

$otp = $data['token'] ?? '';
$password = $data['password'] ?? '';

if (!$otp || !$password) {
    echo json_encode(["success" => false, "message" => "Données manquantes"]);
    exit;
}

// 🔍 check OTP
$stmt = $pdo->prepare("
    SELECT id_utilisateur
    FROM utilisateurs
    WHERE reset_password_token = ?
    AND reset_password_expires > NOW()
");

$stmt->execute([$otp]);

$user = $stmt->fetch();

if (!$user) {
    echo json_encode(["success" => false, "message" => "Code invalide ou expiré"]);
    exit;
}

// 🔐 hash password
$hash = password_hash($password, PASSWORD_DEFAULT);

// update user
$update = $pdo->prepare("
    UPDATE utilisateurs
    SET mot_de_passe = ?,
        reset_password_token = NULL,
        reset_password_expires = NULL
    WHERE id_utilisateur = ?
");

$update->execute([$hash, $user['id_utilisateur']]);

echo json_encode([
    "success" => true,
    "message" => "Mot de passe mis à jour"
]);