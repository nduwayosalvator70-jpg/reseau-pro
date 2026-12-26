<?php
require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['admin']);
$pdo  = Database::connect();

$idUtilisateur = (int) ($user['id_utilisateur'] ?? $user['id'] ?? 0);

if ($idUtilisateur <= 0) {
    http_response_code(403);
    exit('Utilisateur introuvable.');
}

$baseUrl = defined('BASE_URL') ? BASE_URL : '/reseau/';

function e(?string $v): string {
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function photoCandidat(?string $chemin): string {
    return !empty($chemin)
        ? BASE_URL . $chemin
        : BASE_URL . "assets/images/default-avatar.png";
}

function logoEntreprise(?string $logo): string {
    return !empty($logo)
        ? BASE_URL . "uploads/entreprises/" . $logo
        : BASE_URL . "assets/images/default-company.png";
}

function searchUtilisateurs(PDO $pdo, string $like, int $limit): array {
    $stmt = $pdo->prepare("
        SELECT u.id_utilisateur, u.nom, u.prenom, u.type_utilisateur, u.email,
               p.titre_professionnel, a.province,
               (
                   SELECT mp.chemin_fichier FROM medias_profil mp
                   WHERE mp.id_utilisateur = u.id_utilisateur
                     AND mp.type_media = 'photo_profil'
                     AND mp.est_actif = 1
                   ORDER BY mp.id_media DESC LIMIT 1
               ) AS photo
        FROM utilisateurs u
        LEFT JOIN profils p  ON p.id_utilisateur = u.id_utilisateur
        LEFT JOIN adresses a ON a.id_utilisateur = u.id_utilisateur
        WHERE (
            u.nom LIKE ?
            OR u.prenom LIKE ?
            OR CONCAT(u.prenom, ' ', u.nom) LIKE ?
            OR u.email LIKE ?
            OR p.titre_professionnel LIKE ?
        )
        ORDER BY u.id_utilisateur DESC
        LIMIT {$limit}
    ");
    $stmt->execute([$like, $like, $like, $like, $like]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function searchEntreprises(PDO $pdo, string $like, int $limit): array {
    $stmt = $pdo->prepare("
        SELECT e.id_entreprise, e.nom, e.secteur, e.logo, e.statut_verification
        FROM entreprises e
        WHERE e.nom LIKE ? OR e.secteur LIKE ?
        ORDER BY e.nom ASC
        LIMIT {$limit}
    ");
    $stmt->execute([$like, $like]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function searchOffres(PDO $pdo, string $like, int $limit): array {
    $stmt = $pdo->prepare("
        SELECT o.id_offre, o.titre, o.lieu, o.statut,
               e.nom AS entreprise_nom, e.logo AS entreprise_logo
        FROM offres_emploi o
        INNER JOIN entreprises e ON e.id_entreprise = o.id_entreprise
        WHERE o.titre LIKE ? OR o.lieu LIKE ? OR e.nom LIKE ?
        ORDER BY o.date_publication DESC
        LIMIT {$limit}
    ");
    $stmt->execute([$like, $like, $like]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'global_search') {

    header('Content-Type: text/html; charset=utf-8');

    $q = trim((string) ($_POST['q'] ?? ''));

    if (mb_strlen($q) < 2) {
        exit;
    }

    $like = '%' . $q . '%';

    $users       = searchUtilisateurs($pdo, $like, 3);
    $entreprises = searchEntreprises($pdo, $like, 3);
    $offres      = searchOffres($pdo, $like, 3);

    if (empty($users) && empty($entreprises) && empty($offres)) {
        ?>
        <div class="search-empty">
            <i class="fa-solid fa-magnifying-glass"></i>
            <p>Aucun résultat pour « <?= e($q) ?> »</p>
        </div>
        <?php
        exit;
    }
    ?>

    <?php if (!empty($users)): ?>
        <div class="search-category">
            <h4 class="search-category-title">
                <i class="fa-solid fa-users"></i> Utilisateurs
            </h4>
            <?php foreach ($users as $u): ?>
                <a href="#"
                   class="search-item"
                   data-search-link
                   data-search-route="utilisateurs"
                   data-search-id="<?= (int) $u['id_utilisateur'] ?>">
                    <div class="search-item-icon search-item-icon--user">
                        <img src="<?= e(photoCandidat($u['photo'] ?? null)) ?>" alt="">
                    </div>
                    <div class="search-item-body">
                        <strong>
                            <?= e(trim($u['prenom'] . ' ' . $u['nom'])) ?>
                            <span class="search-badge-type"><?= e(ucfirst($u['type_utilisateur'])) ?></span>
                        </strong>
                        <span><?= e($u['email']) ?></span>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($entreprises)): ?>
        <div class="search-category">
            <h4 class="search-category-title">
                <i class="fa-solid fa-building"></i> Entreprises
            </h4>
            <?php foreach ($entreprises as $ent): ?>
                <a href="#"
                   class="search-item"
                   data-search-link
                   data-search-route="entreprises"
                   data-search-id="<?= (int) $ent['id_entreprise'] ?>">
                    <div class="search-item-icon search-item-icon--entreprise">
                        <img src="<?= e(logoEntreprise($ent['logo'])) ?>" alt="">
                    </div>
                    <div class="search-item-body">
                        <strong><?= e($ent['nom']) ?></strong>
                        <span><?= e($ent['secteur'] ?: 'Secteur non précisé') ?></span>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($offres)): ?>
        <div class="search-category">
            <h4 class="search-category-title">
                <i class="fa-solid fa-briefcase"></i> Offres
            </h4>
            <?php foreach ($offres as $o): ?>
                <a href="#"
                   class="search-item"
                   data-search-link
                   data-search-route="offres"
                   data-search-id="<?= (int) $o['id_offre'] ?>">
                    <div class="search-item-icon search-item-icon--offre">
                        <img src="<?= e(logoEntreprise($o['entreprise_logo'])) ?>" alt="">
                    </div>
                    <div class="search-item-body">
                        <strong><?= e($o['titre']) ?></strong>
                        <span><?= e($o['entreprise_nom']) ?> • <?= e($o['lieu']) ?></span>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="search-see-all" data-see-all>
        <span>Voir tous les résultats pour « <strong><?= e($q) ?></strong> »</span>
        <i class="fa-solid fa-arrow-right"></i>
    </div>

    <?php
    exit;
}

$q = trim((string) ($_GET['q'] ?? $_POST['q'] ?? ''));
$like = $q !== '' ? '%' . $q . '%' : '';

$users       = $q !== '' ? searchUtilisateurs($pdo, $like, 30) : [];
$entreprises = $q !== '' ? searchEntreprises($pdo, $like, 30) : [];
$offres      = $q !== '' ? searchOffres($pdo, $like, 30) : [];

$total = count($users) + count($entreprises) + count($offres);
?>

<link rel="stylesheet" href="<?= $baseUrl ?>assets/css/shared/recherche.css">

<div class="recherche-page">

    <div class="recherche-header">
        <h1>
            <i class="fa-solid fa-magnifying-glass"></i>
            Résultats de recherche
        </h1>
        <p class="recherche-query">
            <?php if ($q !== ''): ?>
                <?= $total ?> résultat<?= $total > 1 ? 's' : '' ?> pour
                « <strong><?= e($q) ?></strong> »
            <?php else: ?>
                Saisissez un terme pour lancer une recherche
            <?php endif; ?>
        </p>
    </div>

    <?php if ($q === ''): ?>

        <div class="recherche-empty">
            <i class="fa-solid fa-magnifying-glass"></i>
            <h3>Aucun terme de recherche</h3>
            <p>Utilisez le champ de recherche en haut pour trouver des utilisateurs, des entreprises ou des offres.</p>
        </div>

    <?php elseif ($total === 0): ?>

        <div class="recherche-empty">
            <i class="fa-solid fa-face-frown"></i>
            <h3>Aucun résultat trouvé</h3>
            <p>Aucun élément ne correspond à « <?= e($q) ?> ».</p>
        </div>

    <?php else: ?>

        <div class="recherche-sections">

            <section class="recherche-section">
                <header class="recherche-section-header">
                    <h2><i class="fa-solid fa-users"></i> Utilisateurs</h2>
                    <span class="recherche-count"><?= count($users) ?></span>
                </header>
                <div class="recherche-list">
                    <?php if (empty($users)): ?>
                        <p class="recherche-section-empty">Aucun utilisateur trouvé.</p>
                    <?php else: ?>
                        <?php foreach ($users as $u): ?>
                            <a href="#" class="recherche-card"
                               data-search-link
                               data-search-route="utilisateurs"
                               data-search-id="<?= (int) $u['id_utilisateur'] ?>">
                                <div class="recherche-card-icon">
                                    <img src="<?= e(photoCandidat($u['photo'] ?? null)) ?>" alt="">
                                </div>
                                <div class="recherche-card-body">
                                    <strong>
                                        <?= e(trim($u['prenom'] . ' ' . $u['nom'])) ?>
                                        <span class="search-badge-type"><?= e(ucfirst($u['type_utilisateur'])) ?></span>
                                    </strong>
                                    <span><?= e($u['email']) ?></span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <section class="recherche-section">
                <header class="recherche-section-header">
                    <h2><i class="fa-solid fa-building"></i> Entreprises</h2>
                    <span class="recherche-count"><?= count($entreprises) ?></span>
                </header>
                <div class="recherche-list">
                    <?php if (empty($entreprises)): ?>
                        <p class="recherche-section-empty">Aucune entreprise trouvée.</p>
                    <?php else: ?>
                        <?php foreach ($entreprises as $ent): ?>
                            <a href="#" class="recherche-card"
                               data-search-link
                               data-search-route="entreprises"
                               data-search-id="<?= (int) $ent['id_entreprise'] ?>">
                                <div class="recherche-card-icon">
                                    <img src="<?= e(logoEntreprise($ent['logo'])) ?>" alt="">
                                </div>
                                <div class="recherche-card-body">
                                    <strong><?= e($ent['nom']) ?></strong>
                                    <span><?= e($ent['secteur'] ?: 'Secteur non précisé') ?></span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <section class="recherche-section">
                <header class="recherche-section-header">
                    <h2><i class="fa-solid fa-briefcase"></i> Offres</h2>
                    <span class="recherche-count"><?= count($offres) ?></span>
                </header>
                <div class="recherche-list">
                    <?php if (empty($offres)): ?>
                        <p class="recherche-section-empty">Aucune offre trouvée.</p>
                    <?php else: ?>
                        <?php foreach ($offres as $o): ?>
                            <a href="#" class="recherche-card"
                               data-search-link
                               data-search-route="offres"
                               data-search-id="<?= (int) $o['id_offre'] ?>">
                                <div class="recherche-card-icon">
                                    <img src="<?= e(logoEntreprise($o['entreprise_logo'])) ?>" alt="">
                                </div>
                                <div class="recherche-card-body">
                                    <strong><?= e($o['titre']) ?></strong>
                                    <span><?= e($o['entreprise_nom']) ?> • <?= e($o['lieu']) ?></span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

        </div>

    <?php endif; ?>

</div>

<script>
(function () {
    function bind() {
        document.querySelectorAll(".recherche-page [data-search-link]").forEach(el => {
            el.addEventListener("click", function (e) {
                e.preventDefault();
                const route = this.dataset.searchRoute;
                const id = this.dataset.searchId;
                if (route && typeof window.loadPage === "function") {
                    window.loadPage(route, true);
                }
            });
        });
    }
    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", bind);
    } else {
        bind();
    }
})();
</script>