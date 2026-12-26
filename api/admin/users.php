<?php
header("Content-Type: application/json");

require_once "../../config/database.php";

try {

    $pdo = Database::connect();

    $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
    $search = trim($_GET['search'] ?? '');

    $limit = 20;
    $offset = ($page - 1) * $limit;

    $sql = "SELECT id_utilisateur, nom, prenom, email, statut_compte
            FROM utilisateurs";

    $params = [];

    // 🔥 SEARCH FIXÉ (pas de paramètre réutilisé)
    if ($search !== '') {

        $sql .= " WHERE nom LIKE :nom
                  OR prenom LIKE :prenom
                  OR email LIKE :email";

        $params[':nom'] = "%{$search}%";
        $params[':prenom'] = "%{$search}%";
        $params[':email'] = "%{$search}%";
    }

    // pagination
    $sql .= " ORDER BY id_utilisateur DESC LIMIT $limit OFFSET $offset";

    $stmt = $pdo->prepare($sql);

    // bind dynamique
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }

    $stmt->execute();

    $users = $stmt->fetchAll();

    echo json_encode([
        "success" => true,
        "data" => $users
    ]);

} catch (Exception $e) {

    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);
}