<?php
require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['recruteur']);
$pdo  = Database::connect();

$idUtilisateur = $user['id_utilisateur'] ?? $user['id'] ?? 0;

if (!$idUtilisateur) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Utilisateur introuvable.']);
    exit;
}

/*==========================================================
HELPERS
==========================================================*/

function jsonResponse(array $data): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function getIdEntreprise(PDO $pdo, int $idUtilisateur): ?int
{
    $stmt = $pdo->prepare("SELECT id_entreprise FROM entreprises WHERE id_utilisateur = ?");
    $stmt->execute([$idUtilisateur]);
    $id = $stmt->fetchColumn();
    return $id ? (int) $id : null;
}

function timeAgoFr(string $datetime): string
{
    $ts = strtotime($datetime);
    $diff = time() - $ts;
    if ($diff < 60) return "À l'instant";
    if ($diff < 3600) return "Il y a " . floor($diff / 60) . " min";
    if ($diff < 86400) return "Il y a " . floor($diff / 3600) . " h";
    if ($diff < 7 * 86400) return "Il y a " . floor($diff / 86400) . " j";
    return date('d/m/Y', $ts);
}

const OFFRE_STATUT_LABELS = [
    'active'    => 'Active',
    'fermee'    => 'Fermée',
    'expiree'   => 'Expirée',
    'brouillon' => 'Brouillon',
];

/*==========================================================
POINT D'ENTRÉE POST — JSON uniquement
==========================================================*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';
    $idEntreprise = getIdEntreprise($pdo, $idUtilisateur);

    try {

        if (!$idEntreprise) {
            jsonResponse(['success' => false, 'message' => 'Aucune entreprise associée à ce compte.', 'no_entreprise' => true]);
        }

        /*======================================================
        STATISTIQUES RAPIDES
        ======================================================*/
        if ($action === 'get_stats') {

            $stmt = $pdo->prepare("SELECT COUNT(*) FROM offres_emploi WHERE id_entreprise = ?");
            $stmt->execute([$idEntreprise]);
            $toutes = (int) $stmt->fetchColumn();

            $stmt = $pdo->prepare("SELECT COUNT(*) FROM offres_emploi WHERE id_entreprise = ? AND statut = 'active'");
            $stmt->execute([$idEntreprise]);
            $actives = (int) $stmt->fetchColumn();

            $stmt = $pdo->prepare("SELECT COUNT(*) FROM offres_emploi WHERE id_entreprise = ? AND statut = 'brouillon'");
            $stmt->execute([$idEntreprise]);
            $brouillons = (int) $stmt->fetchColumn();

            $stmt = $pdo->prepare("SELECT COUNT(*) FROM offres_emploi WHERE id_entreprise = ? AND statut IN ('fermee', 'expiree')");
            $stmt->execute([$idEntreprise]);
            $cloturees = (int) $stmt->fetchColumn();

            jsonResponse([
                'success' => true,
                'stats' => [
                    'toutes' => $toutes,
                    'actives' => $actives,
                    'brouillons' => $brouillons,
                    'cloturees' => $cloturees,
                ],
            ]);
        }

        /*======================================================
        LISTE DES OFFRES (recherche + filtre)
        ======================================================*/
        elseif ($action === 'get_offers') {

            $q = trim($_POST['q'] ?? '');
            $filtre = trim($_POST['filtre'] ?? 'toutes');

            $sql = "
                SELECT o.id_offre, o.titre, o.lieu, o.type_contrat, o.statut,
                       o.date_publication, o.date_limite,
                       (SELECT COUNT(*) FROM candidatures WHERE id_offre = o.id_offre) AS nb_candidatures
                FROM offres_emploi o
                WHERE o.id_entreprise = ?
            ";
            $params = [$idEntreprise];

            if ($filtre === 'actives') {
                $sql .= " AND o.statut = 'active'";
            } elseif ($filtre === 'brouillons') {
                $sql .= " AND o.statut = 'brouillon'";
            } elseif ($filtre === 'cloturees') {
                $sql .= " AND o.statut IN ('fermee', 'expiree')";
            }

            if ($q !== '') {
                $sql .= " AND (o.titre LIKE ? OR o.lieu LIKE ? OR o.description LIKE ?)";
                $like = '%' . $q . '%';
                array_push($params, $like, $like, $like);
            }

            $sql .= " ORDER BY o.date_publication DESC";

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $offres = array_map(function ($o) {
                $expireBientot = false;
                if ($o['statut'] === 'active') {
                    $heuresAvantLimite = (strtotime($o['date_limite'] . ' 23:59:59') - time()) / 3600;
                    $expireBientot = $heuresAvantLimite > 0 && $heuresAvantLimite <= 48;
                }

                return [
                    'id_offre' => (int) $o['id_offre'],
                    'titre' => $o['titre'],
                    'lieu' => $o['lieu'],
                    'type_contrat' => $o['type_contrat'],
                    'statut' => $o['statut'],
                    'statut_label' => OFFRE_STATUT_LABELS[$o['statut']] ?? $o['statut'],
                    'expire_bientot' => $expireBientot,
                    'date_publication' => timeAgoFr($o['date_publication']),
                    'date_limite' => date('d/m/Y', strtotime($o['date_limite'])),
                    'nb_candidatures' => (int) $o['nb_candidatures'],
                ];
            }, $rows);

            jsonResponse(['success' => true, 'offres' => $offres]);
        }

        /*======================================================
        FERMER / RÉACTIVER UNE OFFRE
        ======================================================*/
        elseif ($action === 'toggle_offer_status') {

            $idOffre = (int) ($_POST['id_offre'] ?? 0);

            $stmt = $pdo->prepare("SELECT statut FROM offres_emploi WHERE id_offre = ? AND id_entreprise = ?");
            $stmt->execute([$idOffre, $idEntreprise]);
            $statutActuel = $stmt->fetchColumn();

            if ($statutActuel === false) {
                throw new Exception("Offre introuvable ou vous n'êtes pas autorisé à la modifier.");
            }

            $nouveauStatut = $statutActuel === 'active' ? 'fermee' : 'active';

            $pdo->prepare("UPDATE offres_emploi SET statut = ? WHERE id_offre = ? AND id_entreprise = ?")
                ->execute([$nouveauStatut, $idOffre, $idEntreprise]);

            jsonResponse([
                'success' => true,
                'nouveau_statut' => $nouveauStatut,
                'nouveau_statut_label' => OFFRE_STATUT_LABELS[$nouveauStatut],
                'message' => $nouveauStatut === 'fermee' ? 'Offre désactivée.' : 'Offre réactivée.',
            ]);
        }

        else {
            throw new Exception("Action inconnue : " . htmlspecialchars($action));
        }

    } catch (Throwable $e) {
        jsonResponse(['success' => false, 'message' => $e->getMessage()]);
    }
}

?>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/recruteur/mes_offres.css">

<div class="mo-page" id="mesOffresPage" data-view-url="<?= BASE_URL ?>pages/recruteur/views/mes_offres.php">

    <div class="mo-header">
        <div>
            <h1>Mes offres</h1>
            <p>Gérez vos offres d'emploi et suivez leur activité.</p>
        </div>
        <button type="button" class="primary-action" id="moPublishBtn">+ Publier une offre</button>
    </div>

    <section class="mo-stats" id="moStats">
        <div class="mo-stat" data-filter="toutes">
            <span class="mo-stat-value" id="moStatToutes">0</span>
            <span class="mo-stat-label">Toutes les offres</span>
        </div>
        <div class="mo-stat" data-filter="actives">
            <span class="mo-stat-value" id="moStatActives">0</span>
            <span class="mo-stat-label">Offres actives</span>
        </div>
        <div class="mo-stat" data-filter="brouillons">
            <span class="mo-stat-value" id="moStatBrouillons">0</span>
            <span class="mo-stat-label">Brouillons</span>
        </div>
        <div class="mo-stat" data-filter="cloturees">
            <span class="mo-stat-value" id="moStatCloturees">0</span>
            <span class="mo-stat-label">Clôturées</span>
        </div>
    </section>

    <div class="mo-toolbar">
        <div class="mo-search-bar">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" id="moSearchInput" placeholder="Rechercher une offre...">
        </div>
        <div class="mo-filters" id="moFilters">
            <button class="mo-filter active" data-filter="toutes">Toutes</button>
            <button class="mo-filter" data-filter="actives">Actives</button>
            <button class="mo-filter" data-filter="brouillons">Brouillons</button>
            <button class="mo-filter" data-filter="cloturees">Clôturées</button>
        </div>
    </div>

    <div class="mo-list" id="moList">
        <div class="mo-skeleton-card"></div>
        <div class="mo-skeleton-card"></div>
    </div>

    <div class="mo-toast-container" id="moToastContainer"></div>

</div>

<script src="<?= BASE_URL ?>assets/js/recruteur/mes_offres.js"></script>