<?php
header("Content-Type: application/json");

require_once "../../config/database.php";

try {

    $pdo = Database::connect();

    $data = json_decode(file_get_contents("php://input"), true);

    $id = $data['id'] ?? null;
    $action = $data['action'] ?? null;

    if (!$id || !$action) {
        echo json_encode([
            "success" => false,
            "message" => "Données manquantes"
        ]);
        exit;
    }

    if ($action === "block") {
        $status = "bloque";
    } elseif ($action === "unblock") {
        $status = "actif";
    } else {
        echo json_encode([
            "success" => false,
            "message" => "Action invalide"
        ]);
        exit;
    }

    $stmt = $pdo->prepare("
        UPDATE utilisateurs
        SET statut_compte = ?
        WHERE id_utilisateur = ?
    ");

    $stmt->execute([$status, $id]);

    echo json_encode([
        "success" => true,
        "status" => $status,
        "message" => "Statut mis à jour"
    ]);

} catch (Exception $e) {

    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);
}