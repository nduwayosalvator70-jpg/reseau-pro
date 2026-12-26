<?php
header("Content-Type: application/json");

require_once "../../config/database.php";
require_once "../../config/helpers.php";
require_once "../../config/check_auth.php";

$user = checkAuth(['candidat']);

$limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 10;
$offset = isset($_GET['offset']) ? (int) $_GET['offset'] : 0;

if ($limit <= 0) {
    $limit = 10;
}

if ($offset < 0) {
    $offset = 0;
}

try {
    $pdo = Database::connect();

    $sql = "
        SELECT
            p.id_publication,
            p.id_utilisateur,
            p.contenu,
            p.type_publication,
            p.visibilite,
            p.statut,
            p.created_at,
            u.nom,
            u.prenom,
            u.type_utilisateur
        FROM publications p
        INNER JOIN utilisateurs u ON u.id_utilisateur = p.id_utilisateur
        WHERE p.statut = 'actif'
          AND p.visibilite IN ('public', 'connexions')
        ORDER BY p.created_at DESC, p.id_publication DESC
        LIMIT :lim OFFSET :off
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':lim', (int)$limit, PDO::PARAM_INT);
    $stmt->bindValue(':off', (int)$offset, PDO::PARAM_INT);
    $stmt->execute();

    $publications = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($publications as &$publication) {
        $publication['auteur'] = trim(($publication['prenom'] ?? '') . ' ' . ($publication['nom'] ?? ''));
        $publication['created_at_fr'] = !empty($publication['created_at'])
            ? date('d/m/Y H:i', strtotime($publication['created_at']))
            : '';
    }

    sendResponse(true, "Publications récupérées", $publications);

} catch (PDOException $e) {
    error_log("GET_ACCUEIL_PUBLICATIONS ERROR: " . $e->getMessage());

    sendResponse(false, "Erreur serveur", [
        "debug" => $e->getMessage()
    ]);
}