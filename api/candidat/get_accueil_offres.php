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
            o.id_offre,
            o.id_entreprise,
            o.titre,
            o.description,
            o.lieu,
            o.type_contrat,
            o.niveau_experience,
            o.salaire_min,
            o.salaire_max,
            o.devise,
            o.date_publication,
            o.date_limite,
            o.teletravail,
            COALESCE(e.nom, CONCAT('Entreprise #', o.id_entreprise)) AS entreprise_nom
        FROM offres_emploi o
        LEFT JOIN entreprises e ON e.id_entreprise = o.id_entreprise
        WHERE o.statut = 'active'
        ORDER BY o.date_publication DESC, o.id_offre DESC
        LIMIT :lim OFFSET :off
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':lim', (int)$limit, PDO::PARAM_INT);
    $stmt->bindValue(':off', (int)$offset, PDO::PARAM_INT);
    $stmt->execute();

    $offres = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($offres as &$offre) {
        $offre['date_publication_fr'] = !empty($offre['date_publication'])
            ? date('d/m/Y H:i', strtotime($offre['date_publication']))
            : '';

        $offre['date_limite_fr'] = !empty($offre['date_limite'])
            ? date('d/m/Y', strtotime($offre['date_limite']))
            : '';
    }

    sendResponse(true, "Offres récupérées", $offres);

} catch (PDOException $e) {
    error_log("GET_ACCUEIL_OFFRES ERROR: " . $e->getMessage());

    sendResponse(false, "Erreur serveur", [
        "debug" => $e->getMessage()
    ]);
}