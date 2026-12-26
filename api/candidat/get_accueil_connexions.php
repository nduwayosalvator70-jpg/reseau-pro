<?php
header("Content-Type: application/json");

require_once "../../config/database.php";
require_once "../../config/helpers.php";
require_once "../../config/check_auth.php";

$user = checkAuth(['candidat']);

$limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 30;
$offset = isset($_GET['offset']) ? (int) $_GET['offset'] : 0;

if ($limit <= 0) {
    $limit = 30;
}
if ($offset < 0) {
    $offset = 0;
}

try {
    $pdo = Database::connect();

    $idUtilisateur = (int) ($user['id_utilisateur'] ?? 0);

    $sql = "
        SELECT
            u.id_utilisateur,
            u.nom,
            u.prenom,
            u.email,
            u.type_utilisateur
        FROM utilisateurs u
        WHERE u.id_utilisateur != :id_utilisateur
          AND u.statut_compte = 'actif'
          AND u.type_utilisateur IN ('candidat', 'recruteur')
          AND u.id_utilisateur NOT IN (
                SELECT CASE
                    WHEN c.expediteur = :id_utilisateur_2 THEN c.destinataire
                    ELSE c.expediteur
                END
                FROM connexions c
                WHERE (c.expediteur = :id_utilisateur_3 OR c.destinataire = :id_utilisateur_4)
          )
        ORDER BY u.created_at DESC, u.id_utilisateur DESC
        LIMIT :lim OFFSET :off
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':id_utilisateur', $idUtilisateur, PDO::PARAM_INT);
    $stmt->bindValue(':id_utilisateur_2', $idUtilisateur, PDO::PARAM_INT);
    $stmt->bindValue(':id_utilisateur_3', $idUtilisateur, PDO::PARAM_INT);
    $stmt->bindValue(':id_utilisateur_4', $idUtilisateur, PDO::PARAM_INT);
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $connexions = $stmt->fetchAll(PDO::FETCH_ASSOC);

    sendResponse(true, "Connexions suggérées récupérées", $connexions);

} catch (PDOException $e) {
    error_log("GET_ACCUEIL_CONNEXIONS ERROR: " . $e->getMessage());
    sendResponse(false, "Erreur serveur");
}