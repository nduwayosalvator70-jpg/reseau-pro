<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once "../../config/database.php";
require_once "../../config/helpers.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, "Méthode non autorisée");
    exit;
}

$data = json_decode(file_get_contents("php://input"), true) ?? [];

if ($data === null) {
    sendResponse(false, "JSON invalide");
    exit;
}

$nom            = trim($data['nom'] ?? '');
$prenom         = trim($data['prenom'] ?? '');
$email          = trim($data['email'] ?? '');
$telephone      = trim($data['telephone'] ?? '');
$mot_de_passe   = $data['mot_de_passe'] ?? '';
$date_naissance = $data['date_naissance'] ?? null;
$genre          = $data['genre'] ?? null;

if (!$nom || !$prenom || !$email || !$mot_de_passe) {
    sendResponse(false, "Champs obligatoires manquants");
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    sendResponse(false, "Email invalide");
    exit;
}

if (strlen($mot_de_passe) < 8) {
    sendResponse(false, "Mot de passe trop court");
    exit;
}

if (!empty($telephone) && !preg_match('/^\+?[0-9]{8,15}$/', $telephone)) {
    sendResponse(false, "Téléphone invalide");
    exit;
}

try {
    $pdo = Database::connect();

    // 🔍 vérifier email
    $check = $pdo->prepare("SELECT id_utilisateur FROM utilisateurs WHERE email = ?");
    $check->execute([$email]);

    if ($check->fetch()) {
        sendResponse(false, "Email déjà utilisé");
        exit;
    }

    $pdo->beginTransaction();

    $hash = password_hash($mot_de_passe, PASSWORD_DEFAULT);

    // 👤 insertion utilisateur
    $stmt = $pdo->prepare("
        INSERT INTO utilisateurs (nom, prenom, email, telephone, mot_de_passe)
        VALUES (?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        $nom,
        $prenom,
        $email,
        $telephone ?: null,
        $hash
    ]);

    $user_id = $pdo->lastInsertId();

    // 👤 profil
    $stmt2 = $pdo->prepare("
        INSERT INTO profils (id_utilisateur, date_naissance, genre)
        VALUES (?, ?, ?)
    ");

    $stmt2->execute([
        $user_id,
        $date_naissance,
        $genre
    ]);

    $pdo->commit();

    sendResponse(true, "Inscription réussie", [
        "user_id" => $user_id
    ]);

} catch (PDOException $e) {

    if ($pdo) {
        $pdo->rollBack();
    }

    error_log("REGISTER ERROR: " . $e->getMessage());

    sendResponse(false, "Erreur serveur");
}