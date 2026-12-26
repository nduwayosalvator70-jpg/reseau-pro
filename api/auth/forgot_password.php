<?php
header("Content-Type: application/json");

require_once "../../config/database.php";
require_once "../../config/mail.php";

$pdo = Database::connect();

$data = json_decode(file_get_contents("php://input"), true);

$email = trim($data['email'] ?? '');

if (!$email) {
    echo json_encode(["success" => false, "message" => "Email requis"]);
    exit;
}

// 🔍 check user
$stmt = $pdo->prepare("SELECT id_utilisateur FROM utilisateurs WHERE email = ?");
$stmt->execute([$email]);

$user = $stmt->fetch();

if (!$user) {
    echo json_encode(["success" => false, "message" => "Email introuvable"]);
    exit;
}

// 🔐 OTP 6 chiffres
$otp = strval(random_int(100000, 999999));
$expire = date("Y-m-d H:i:s", strtotime("+15 minutes"));

// save DB
$update = $pdo->prepare("
    UPDATE utilisateurs
    SET reset_password_token = ?,
        reset_password_expires = ?
    WHERE id_utilisateur = ?
");

$update->execute([$otp, $expire, $user['id_utilisateur']]);

// 📧 email fake
$subject = "Code de réinitialisation";

$body = "
Bonjour,<br><br>
Voici votre code de réinitialisation :<br><br>
<h2>$otp</h2><br>
Ce code expire dans 15 minutes.
";

sendEmail($email, $subject, $body);

echo json_encode([
    "success" => true,
    "message" => "Code envoyé (OTP 6 chiffres)",
    "otp" => $otp
]);